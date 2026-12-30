<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Service;

/**
 * Macht aus Markdown ein Word-Dokument: Überschriften, Listen, Tabellen, Zitate, Code und
 * Links. Bilder werden nicht geladen, von ihnen bleibt der Beschreibungstext.
 */
class DocxWriter {
	private const W = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
	private const TEXT_WIDTH = 9070; // A4 mit 2,5 cm Rand, in Zwanzigstel Punkt
	private const MAX_LEVEL = 8;

	/** @var list<string> Adressen der Links */
	private array $links = [];
	/** @var list<array{ordered:bool, start:int}> */
	private array $lists = [];

	public function fromMarkdown(string $markdown): string {
		$this->links = [];
		$this->lists = [];
		$content = $this->blocks(OfficeTools::read($markdown), []);
		if ($content === '' || str_ends_with($content, '</w:tbl>')) {
			$content .= '<w:p/>'; // Word verlangt nach einer Tabelle einen Absatz.
		}
		return OfficeTools::zip([
			'[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
				. '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
				. '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
				. '<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/></Types>',
			'_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
			'word/_rels/document.xml.rels' => $this->relations(),
			'word/document.xml' => '<w:document ' . self::W . '><w:body>' . $content
				. '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1418" w:right="1418" w:bottom="1418" w:left="1418" w:header="709" w:footer="709" w:gutter="0"/></w:sectPr></w:body></w:document>',
			'word/styles.xml' => $this->styles(),
			'word/numbering.xml' => $this->numbering(),
		]);
	}

	/** @param array{list?:int, level?:int, quote?:int, cell?:bool} $context */
	private function blocks(\DOMNode $parent, array $context): string {
		$out = '';
		$inline = [];
		$flush = function () use (&$out, &$inline, $context): void {
			if (trim(implode('', array_map(static fn (\DOMNode $n): string => $n->textContent, $inline))) !== '') {
				$out .= $this->paragraph($inline, $context);
			}
			$inline = [];
		};
		foreach ($parent->childNodes as $node) {
			$name = $node->nodeName;
			if (!in_array($name, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'ul', 'ol', 'pre', 'blockquote', 'table', 'hr'], true)) {
				$inline[] = $node; // Text und Auszeichnungen ohne eigenen Absatz, etwa in Listenpunkten
				continue;
			}
			$flush();
			$out .= match ($name) {
				'p' => $this->paragraph(iterator_to_array($node->childNodes), $context),
				'ul', 'ol' => $this->list($node, $context),
				'pre' => $this->code($node->textContent, $context),
				'blockquote' => $this->blocks($node, ['quote' => ($context['quote'] ?? 0) + 1] + $context),
				'table' => $this->table($node),
				'hr' => '<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="BFBFBF"/></w:pBdr></w:pPr></w:p>',
				default => $this->paragraph(iterator_to_array($node->childNodes), ['heading' => (int)$name[1]] + $context),
			};
		}
		$flush();
		return $out;
	}

	/** @param array<\DOMNode> $nodes */
	private function paragraph(array $nodes, array $context): string {
		$text = trim(implode('', array_map(static fn (\DOMNode $n): string => $n->textContent, $nodes)));
		$rtl = preg_match('/^[^\p{L}]*[\p{Arabic}\p{Hebrew}\p{Syriac}\p{Thaana}]/u', $text) === 1;
		$style = isset($context['heading']) ? 'Heading' . $context['heading'] : (isset($context['quote']) ? 'Quote' : (isset($context['cell']) ? 'TableText' : ''));
		$level = $context['level'] ?? 0;
		$properties = ($style === '' ? '' : '<w:pStyle w:val="' . $style . '"/>')
			. (isset($context['list']) ? '<w:numPr><w:ilvl w:val="' . $level . '"/><w:numId w:val="' . $context['list'] . '"/></w:numPr>' : '')
			. ($rtl ? '<w:bidi/>' : '')
			. (isset($context['list']) ? '<w:contextualSpacing/>' : $this->indent($context));
		$runs = '';
		foreach ($nodes as $node) {
			$runs .= $this->runs($node, $rtl ? ['rtl' => '<w:rtl/>'] : []);
		}
		return '<w:p>' . ($properties === '' ? '' : '<w:pPr>' . $properties . '</w:pPr>') . $runs . '</w:p>';
	}

	/** Absätze innerhalb eines Listenpunkts und verschachtelte Zitate */
	private function indent(array $context): string {
		$left = (isset($context['inside']) ? ($context['level'] + 1) * 425 : 0) + (($context['quote'] ?? 0) * 425);
		return $left === 0 ? '' : '<w:ind w:left="' . $left . '"/>';
	}

	private function list(\DOMNode $list, array $context): string {
		$this->lists[] = ['ordered' => $list->nodeName === 'ol', 'start' => $list instanceof \DOMElement && $list->hasAttribute('start') ? max(0, (int)$list->getAttribute('start')) : 1];
		$number = count($this->lists);
		$level = isset($context['level']) ? min($context['level'] + 1, self::MAX_LEVEL) : 0;
		$out = '';
		foreach ($list->childNodes as $item) {
			if ($item->nodeName !== 'li') {
				continue;
			}
			// Nur der erste Absatz bekommt das Listenzeichen, der Rest wird eingerückt.
			$first = true;
			$inline = [];
			$add = function (array $nodes) use (&$first, &$out, $context, $number, $level): void {
				if (trim(implode('', array_map(static fn (\DOMNode $n): string => $n->textContent, $nodes))) === '') {
					return;
				}
				$out .= $this->paragraph($nodes, $first ? ['list' => $number, 'level' => $level] : ['inside' => true, 'level' => $level] + $context);
				$first = false;
			};
			foreach ($item->childNodes as $node) {
				if (!in_array($node->nodeName, ['p', 'ul', 'ol', 'pre', 'blockquote', 'table', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr'], true)) {
					$inline[] = $node;
					continue;
				}
				$add($inline);
				$inline = [];
				if ($node->nodeName === 'p') {
					$add(iterator_to_array($node->childNodes));
				} elseif (in_array($node->nodeName, ['ul', 'ol'], true)) {
					$out .= $this->list($node, ['level' => $level]);
				} else {
					$wrapper = $node->ownerDocument->createElement('div');
					$wrapper->appendChild($node->cloneNode(true));
					$out .= $this->blocks($wrapper, ['inside' => true, 'level' => $level]);
					$first = false;
				}
			}
			$add($inline);
		}
		return $out;
	}

	private function code(string $text, array $context): string {
		$out = '';
		foreach (explode("\n", rtrim($text, "\n")) as $line) {
			$out .= '<w:p><w:pPr><w:pStyle w:val="Code"/>' . $this->indent($context) . '</w:pPr>' . $this->run($line, []) . '</w:p>';
		}
		return $out . '<w:p><w:pPr><w:spacing w:after="0" w:line="120" w:lineRule="exact"/></w:pPr></w:p>';
	}

	private function table(\DOMNode $table): string {
		$rows = [];
		foreach ($table->childNodes as $part) {
			foreach ($part->childNodes as $row) {
				if ($row->nodeName === 'tr') {
					$rows[] = [$part->nodeName === 'thead', array_values(array_filter(iterator_to_array($row->childNodes), static fn (\DOMNode $c): bool => in_array($c->nodeName, ['td', 'th'], true)))];
				}
			}
		}
		$columns = max(1, ...array_map(static fn (array $row): int => count($row[1]), $rows ?: [[false, []]]));
		$width = intdiv(self::TEXT_WIDTH, $columns);
		$out = '<w:tbl><w:tblPr><w:tblStyle w:val="TableGrid"/><w:tblW w:w="5000" w:type="pct"/></w:tblPr><w:tblGrid>' . str_repeat('<w:gridCol w:w="' . $width . '"/>', $columns) . '</w:tblGrid>';
		foreach ($rows as [$head, $cells]) {
			$out .= '<w:tr>' . ($head ? '<w:trPr><w:tblHeader/></w:trPr>' : '');
			for ($i = 0; $i < $columns; $i++) {
				$cell = $cells[$i] ?? null;
				$align = $cell instanceof \DOMElement && preg_match('/text-align:\s*(right|center)/', $cell->getAttribute('style'), $m) === 1 ? $m[1] : '';
				$text = $cell === null || trim($cell->textContent) === '' ? '<w:p><w:pPr><w:pStyle w:val="TableText"/></w:pPr></w:p>' : $this->paragraph(iterator_to_array($cell->childNodes), ['cell' => true]);
				if ($align !== '') {
					$text = str_replace('</w:pPr>', '<w:jc w:val="' . $align . '"/></w:pPr>', $text);
				}
				if ($head) {
					$text = str_replace(['<w:rPr>', '<w:r><w:t'], ['<w:rPr><w:b/>', '<w:r><w:rPr><w:b/></w:rPr><w:t'], str_replace('<w:b/>', '', $text));
				}
				$out .= '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/>' . ($head ? '<w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/>' : '') . '</w:tcPr>' . $text . '</w:tc>';
			}
			$out .= '</w:tr>';
		}
		return $out . '</w:tbl><w:p><w:pPr><w:spacing w:after="0" w:line="160" w:lineRule="exact"/></w:pPr></w:p>';
	}

	/** @param array<string, string> $format */
	private function runs(\DOMNode $node, array $format): string {
		if ($node instanceof \DOMText) {
			$text = (string)preg_replace('/\s*\n\s*/u', ' ', $node->data);
			return $this->run($node->previousSibling?->nodeName === 'br' ? ltrim($text) : $text, $format);
		}
		if ($node->nodeName === 'br') {
			return '<w:r><w:br/></w:r>';
		}
		if ($node instanceof \DOMElement && $node->nodeName === 'img') {
			return $this->run($node->getAttribute('alt'), $format);
		}
		$format = match ($node->nodeName) {
			'strong', 'b' => ['b' => '<w:b/>'],
			'em', 'i' => ['i' => '<w:i/>'],
			'del', 's' => ['s' => '<w:strike/>'],
			'code' => ['style' => '<w:rStyle w:val="CodeText"/>'],
			default => [],
		} + $format;
		$link = $node instanceof \DOMElement && $node->nodeName === 'a' && preg_match('#^(https?://|mailto:)#i', $node->getAttribute('href')) === 1 ? $node->getAttribute('href') : '';
		if ($link !== '') {
			$format['style'] = '<w:rStyle w:val="Hyperlink"/>';
		}
		$out = '';
		foreach ($node->childNodes as $child) {
			$out .= $this->runs($child, $format);
		}
		if ($link !== '' && $out !== '') {
			$this->links[] = $link;
			$out = '<w:hyperlink r:id="link' . count($this->links) . '">' . $out . '</w:hyperlink>';
		}
		return $out;
	}

	private function run(string $text, array $format): string {
		if ($text === '') {
			return '';
		}
		// Word besteht auf dieser Reihenfolge.
		$properties = implode('', array_map(static fn (string $key): string => $format[$key] ?? '', ['style', 'b', 'i', 's', 'rtl']));
		$out = '';
		foreach (explode("\t", $text) as $i => $part) {
			$out .= ($i > 0 ? '<w:tab/>' : '') . ($part === '' ? '' : '<w:t xml:space="preserve">' . htmlspecialchars($part, ENT_XML1 | ENT_NOQUOTES) . '</w:t>');
		}
		return '<w:r>' . ($properties === '' ? '' : '<w:rPr>' . $properties . '</w:rPr>') . $out . '</w:r>';
	}

	private function relations(): string {
		$type = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
		$out = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="styles" Type="' . $type . 'styles" Target="styles.xml"/><Relationship Id="numbering" Type="' . $type . 'numbering" Target="numbering.xml"/>';
		foreach ($this->links as $i => $link) {
			$out .= '<Relationship Id="link' . ($i + 1) . '" Type="' . $type . 'hyperlink" Target="' . htmlspecialchars($link, ENT_XML1 | ENT_QUOTES) . '" TargetMode="External"/>';
		}
		return $out . '</Relationships>';
	}

	private function numbering(): string {
		$out = '<w:numbering ' . self::W . '>';
		foreach (['bullet', 'decimal'] as $id => $type) {
			$out .= '<w:abstractNum w:abstractNumId="' . $id . '"><w:multiLevelType w:val="hybridMultilevel"/>';
			for ($level = 0; $level <= self::MAX_LEVEL; $level++) {
				$text = $type === 'bullet' ? ['•', '◦', '▪'][$level % 3] : '%' . ($level + 1) . '.';
				$out .= '<w:lvl w:ilvl="' . $level . '"><w:start w:val="1"/><w:numFmt w:val="' . $type . '"/><w:lvlText w:val="' . $text . '"/><w:lvlJc w:val="left"/>'
					. '<w:pPr><w:ind w:left="' . ($level + 1) * 425 . '" w:hanging="425"/></w:pPr></w:lvl>';
			}
			$out .= '</w:abstractNum>';
		}
		foreach ($this->lists as $i => $list) {
			// Jede Liste zählt für sich, sonst liefe die Nummerierung durchs ganze Dokument.
			$out .= '<w:num w:numId="' . ($i + 1) . '"><w:abstractNumId w:val="' . (int)$list['ordered'] . '"/>';
			for ($level = 0; $list['ordered'] && $level <= self::MAX_LEVEL; $level++) {
				$out .= '<w:lvlOverride w:ilvl="' . $level . '"><w:startOverride w:val="' . $list['start'] . '"/></w:lvlOverride>';
			}
			$out .= '</w:num>';
		}
		return $out . '</w:numbering>';
	}

	private function styles(): string {
		$style = static fn (string $id, string $name, string $paragraph, string $run, string $base = 'Normal'): string => '<w:style w:type="paragraph" w:styleId="' . $id . '"><w:name w:val="' . $name . '"/><w:basedOn w:val="' . $base . '"/>'
			. (str_starts_with($id, 'Heading') ? '<w:next w:val="Normal"/>' : '') . '<w:qFormat/><w:pPr>' . $paragraph . '</w:pPr><w:rPr>' . $run . '</w:rPr></w:style>';
		$out = '<w:styles ' . self::W . '><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr></w:rPrDefault>'
			. '<w:pPrDefault><w:pPr><w:spacing w:after="140" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
			. '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>';
		foreach ([32, 28, 25, 23, 22, 22] as $i => $size) {
			$out .= $style('Heading' . ($i + 1), 'heading ' . ($i + 1), '<w:keepNext/><w:keepLines/><w:spacing w:before="' . ($i === 0 ? 240 : 200) . '" w:after="80"/><w:outlineLvl w:val="' . $i . '"/>', '<w:b/><w:bCs/><w:sz w:val="' . $size . '"/><w:szCs w:val="' . $size . '"/>');
		}
		return $out
			. $style('Quote', 'Quote', '<w:pBdr><w:left w:val="single" w:sz="18" w:space="8" w:color="BFBFBF"/></w:pBdr>', '<w:color w:val="595959"/>')
			. $style('Code', 'Code', '<w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/><w:spacing w:after="0" w:line="240" w:lineRule="auto"/>', '<w:rFonts w:ascii="Consolas" w:hAnsi="Consolas" w:cs="Consolas"/><w:sz w:val="19"/><w:szCs w:val="19"/>')
			. $style('TableText', 'Table Text', '<w:spacing w:before="40" w:after="40" w:line="240" w:lineRule="auto"/>', '')
			. '<w:style w:type="character" w:styleId="CodeText"><w:name w:val="Code Text"/><w:rPr><w:rFonts w:ascii="Consolas" w:hAnsi="Consolas" w:cs="Consolas"/><w:sz w:val="20"/><w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/></w:rPr></w:style>'
			. '<w:style w:type="character" w:styleId="Hyperlink"><w:name w:val="Hyperlink"/><w:rPr><w:color w:val="0563C1"/><w:u w:val="single"/></w:rPr></w:style>'
			. '<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/><w:tblPr><w:tblInd w:w="0" w:type="dxa"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="108" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="108" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
			. '<w:style w:type="table" w:styleId="TableGrid"><w:name w:val="Table Grid"/><w:basedOn w:val="TableNormal"/><w:tblPr><w:tblBorders>' . implode('', array_map(static fn (string $side): string => '<w:' . $side . ' w:val="single" w:sz="4" w:space="0" w:color="BFBFBF"/>', ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])) . '</w:tblBorders></w:tblPr></w:style>'
			. '</w:styles>';
	}
}
