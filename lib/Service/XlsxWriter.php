<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Service;

/** Macht aus Markdown-Tabellen eine Excel-Datei mit einem Blatt je Tabelle. Ohne Tabelle wird der Text als CSV gelesen. */
class XlsxWriter {
	private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	private const RELATIONS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	private const MAX_CELL = 32767;
	private const MAX_WIDTH = 60;
	private const CURRENCIES = ['€' => '€', '$' => '$', '£' => '£', 'EUR' => '€', 'USD' => '$', 'GBP' => '£', 'CHF' => 'CHF'];

	/**
	 * Nur diese Funktionen kommen als Formel in die Datei, alles andere bleibt Text. Formeln
	 * können sonst beim Öffnen Daten an fremde Server schicken, etwa mit WEBSERVICE.
	 */
	private const FUNCTIONS = ['SUM', 'AVERAGE', 'MIN', 'MAX', 'COUNT', 'COUNTA', 'COUNTIF', 'SUMIF', 'AVERAGEIF', 'SUMPRODUCT', 'PRODUCT', 'MEDIAN',
		'ROUND', 'ROUNDUP', 'ROUNDDOWN', 'ABS', 'INT', 'MOD', 'SQRT', 'POWER', 'IF', 'AND', 'OR', 'NOT', 'IFERROR', 'TODAY', 'YEAR', 'MONTH', 'DAY', 'DAYS'];

	/** @var array<string, int> Zellformat => Nummer */
	private array $styles = [];
	/** @var array<string, int> Zahlenformat => Nummer */
	private array $formats = [];
	private string $decimal = '.';

	public function fromText(string $text, string $locale): string {
		$this->styles = [];
		$this->formats = [];
		$this->decimal = (new \NumberFormatter($locale, \NumberFormatter::DECIMAL))->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL) === ',' ? ',' : '.';
		$this->style('General', false, false); // Nummer 0 ist die Vorgabe
		$sheets = $this->tables($text) ?: ['Sheet1' => $this->csv($text)];

		$types = $list = $relations = '';
		$files = [];
		$number = 0;
		foreach ($sheets as $name => $rows) {
			$number++;
			$files["xl/worksheets/sheet$number.xml"] = $this->sheet($rows);
			$types .= '<Override PartName="/xl/worksheets/sheet' . $number . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
			$list .= '<sheet name="' . self::escape((string)$name) . '" sheetId="' . $number . '" r:id="rId' . $number . '"/>';
			$relations .= '<Relationship Id="rId' . $number . '" Type="' . self::RELATIONS . '/worksheet" Target="worksheets/sheet' . $number . '.xml"/>';
		}
		return OfficeTools::zip([
			'[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
				. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
				. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>',
			'_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . self::RELATIONS . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
			// Die Datei enthält keine Ergebnisse, deshalb beim Öffnen alles berechnen.
			'xl/workbook.xml' => '<workbook xmlns="' . self::MAIN . '" xmlns:r="' . self::RELATIONS . '"><sheets>' . $list . '</sheets><calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>',
			'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $relations . '<Relationship Id="styles" Type="' . self::RELATIONS . '/styles" Target="styles.xml"/></Relationships>',
			'xl/styles.xml' => $this->stylesheet(),
		] + $files);
	}

	/** @return array<string, list<list<array{string, bool}>>> Blattname => Zeilen mit Text und Fettdruck */
	private function tables(string $markdown): array {
		$sheets = [];
		$xpath = new \DOMXPath(($body = OfficeTools::read($markdown))->ownerDocument);
		foreach ($xpath->query('.//table', $body) ?: [] as $table) {
			$rows = [];
			foreach ($xpath->query('.//tr', $table) ?: [] as $row) {
				$cells = [];
				foreach ($xpath->query('./th|./td', $row) ?: [] as $cell) {
					foreach (iterator_to_array($xpath->query('.//br', $cell) ?: []) as $break) {
						$break->parentNode->replaceChild($break->ownerDocument->createTextNode("\n"), $break);
					}
					$text = trim($cell->textContent);
					$strong = $xpath->query('./strong', $cell)->item(0);
					$cells[] = [$text, $cell->nodeName === 'th' || ($text !== '' && $strong !== null && trim($strong->textContent) === $text)];
				}
				$rows[] = $cells;
			}
			$heading = $xpath->query('preceding::*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6][1]', $table)->item(0)?->textContent ?? '';
			$sheets[$this->sheetName($heading, $sheets)] = $rows;
		}
		return $sheets;
	}

	private function sheetName(string $name, array $taken): string {
		$name = trim((string)preg_replace('/[\[\]:*?\/\\\\\s]+/u', ' ', $name), " '");
		// „History“ ist in Excel als Blattname verboten.
		$name = $name === '' || strtolower($name) === 'history' ? 'Sheet' . (count($taken) + 1) : trim(mb_substr($name, 0, 31), " '");
		$used = array_map(static fn (int|string $key): string => mb_strtolower((string)$key), array_keys($taken));
		for ($i = 2, $free = $name; in_array(mb_strtolower($free), $used, true); $i++) {
			$free = mb_substr($name, 0, 30 - strlen(" $i")) . " $i";
		}
		return $free;
	}

	/** @return list<list<array{string, bool}>> */
	private function csv(string $text): array {
		$text = trim(OfficeTools::clean($text));
		$first = strtok($text, "\n") ?: '';
		$counts = [';' => substr_count($first, ';'), "\t" => substr_count($first, "\t"), ',' => substr_count($first, ',')];
		arsort($counts);
		$delimiter = reset($counts) === 0 ? "\t" : (string)key($counts);
		$stream = fopen('php://temp', 'rb+');
		fwrite($stream, $text);
		rewind($stream);
		$rows = [];
		while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
			$head = $rows === [] && $counts[$delimiter] > 0;
			$rows[] = array_map(static fn (?string $cell): array => [trim((string)$cell), $head], $cells);
		}
		fclose($stream);
		return $rows;
	}

	/** @param list<list<array{string, bool}>> $rows */
	private function sheet(array $rows): string {
		$widths = [];
		$data = '';
		foreach ($rows as $r => $cells) {
			$data .= '<row r="' . ($r + 1) . '">';
			foreach ($cells as $c => [$text, $bold]) {
				if ($text === '') {
					continue;
				}
				$longest = max(array_map(mb_strlen(...), explode("\n", $text)));
				$widths[$c] = max($widths[$c] ?? 8, min(self::MAX_WIDTH, $longest + 2));
				$data .= $this->cell(self::column($c) . ($r + 1), $text, $bold, $longest + 2 > self::MAX_WIDTH || str_contains($text, "\n"));
			}
			$data .= '</row>';
		}
		ksort($widths);
		$columns = '';
		foreach ($widths as $c => $width) {
			$columns .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $width . '" customWidth="1"/>';
		}
		// Die Kopfzeile bleibt beim Blättern stehen.
		return '<worksheet xmlns="' . self::MAIN . '"><sheetViews><sheetView workbookViewId="0">' . (count($rows) > 1 ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>' : '') . '</sheetView></sheetViews>'
			. ($columns === '' ? '' : '<cols>' . $columns . '</cols>') . '<sheetData>' . $data . '</sheetData></worksheet>';
	}

	private function cell(string $address, string $text, bool $bold, bool $wrap): string {
		if (self::isSafeFormula($text)) {
			return '<c r="' . $address . '" s="' . $this->style('General', $bold, false) . '"><f>' . self::escape(substr($text, 1)) . '</f></c>';
		}
		$value = $this->date($text) ?? $this->number($text);
		if ($value !== null) {
			return '<c r="' . $address . '" s="' . $this->style($value[1], $bold, false) . '"><v>' . $value[0] . '</v></c>';
		}
		return '<c r="' . $address . '" s="' . $this->style('General', $bold, $wrap) . '" t="inlineStr"><is><t xml:space="preserve">' . self::escape(mb_substr($text, 0, self::MAX_CELL)) . '</t></is></c>';
	}

	private static function isSafeFormula(string $text): bool {
		if (preg_match('/^=(?>"[^"]*"|\$?[A-Z]{1,3}\$?\d{1,7}|[A-Z]+(?=\()|\d+(?:\.\d+)?|[-+*\/^&<>=(),:% ])+$/', $text) !== 1 || strlen($text) > 1000) {
			return false;
		}
		preg_match_all('/([A-Z]+)\(/', (string)preg_replace('/"[^"]*"/', '', $text), $found);
		return array_diff($found[1], self::FUNCTIONS) === [];
	}

	/** @return ?array{string, string} Zahl der Tage seit 1900 und Format */
	private function date(string $text): ?array {
		if (preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $text, $m) === 1) {
			[, $year, $month, $day] = $m;
			$format = 'yyyy\-mm\-dd';
		} elseif (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $text, $m) === 1) {
			[, $day, $month, $year] = $m;
			$format = 'dd\.mm\.yyyy';
		} else {
			return null;
		}
		// Excel hält 1900 für ein Schaltjahr, ab März stimmt die Zählung.
		if (!checkdate((int)$month, (int)$day, (int)$year) || (int)$year < 1901) {
			return null;
		}
		$days = (new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC')))->diff(new \DateTimeImmutable("$year-$month-$day", new \DateTimeZone('UTC')))->days;
		return [(string)$days, $format];
	}

	/**
	 * Zahlen in deutscher und englischer Schreibweise, auch mit Währung oder Prozent.
	 *
	 * @return ?array{string, string} Wert und Format, null bei Text wie Telefonnummern oder „007“
	 */
	private function number(string $text): ?array {
		$symbols = implode('|', array_map(static fn (string $s): string => preg_quote($s, '/'), array_keys(self::CURRENCIES)));
		if (preg_match('/^([-+−]?)\s?(' . $symbols . ')?\s?([-−]?)(\d[\d.,\'’\x{A0}\x{202F}]*)\s?(' . $symbols . '|%)?$/u', $text, $m) !== 1) {
			return null;
		}
		$before = $m[2];
		$after = $m[5] ?? '';
		if (($before !== '' && $after !== '') || ($m[1] !== '' && $m[3] !== '')) {
			return null;
		}
		$value = $this->plain($m[4]);
		if ($value === null) {
			return null;
		}
		$places = strlen(substr(strrchr($value, '.') ?: '', 1));
		$grouped = preg_match('/^\d+(?:[.,]\d+)?$/', $m[4]) !== 1 || ($places === 0 && preg_match('/[.,]/', $m[4]) === 1);
		$format = ($grouped ? '#,##0' : '0') . ($places > 0 ? '.' . str_repeat('0', min($places, 10)) : '');
		if ($after === '%') {
			// Verschiebt nur das Komma, damit aus 19 % nicht 0,19000000000000003 wird.
			$value = rtrim(rtrim(number_format((float)$value / 100, $places + 2, '.', ''), '0'), '.');
			$format .= '%';
		} elseif ($before !== '' || $after !== '') {
			$symbol = '"' . self::CURRENCIES[$before . $after] . '"';
			$format = $before !== '' ? $symbol . $format : $format . ' ' . $symbol;
		} elseif (!$grouped && $places === 0) {
			$format = 'General';
		}
		return [(in_array($m[1] . $m[3], ['-', '−'], true) ? '-' : '') . $value, $format];
	}

	/** „1.234,56“ und „1,234.56“ als „1234.56“, null wenn es keine eindeutige Zahl ist */
	private function plain(string $digits): ?string {
		$digits = (string)preg_replace('/[\'’\x{A0}\x{202F}](?=\d{3}(?!\d))/u', '', $digits);
		if (preg_match('/^[\d.,]+$/', $digits) !== 1) {
			return null;
		}
		$last = max((int)strrpos($digits, '.'), (int)strrpos($digits, ','));
		$decimal = $last === 0 ? '' : $digits[$last];
		if ($decimal !== '') {
			$other = $decimal === '.' ? ',' : '.';
			$count = substr_count($digits, $decimal);
			// „1.200“ allein ist mehrdeutig, dann entscheidet die Schreibweise des Nutzers.
			$group = $count > 1 || ($count === 1 && !str_contains($digits, $other) && strlen($digits) - $last === 4 && $digits[0] !== '0' && $last <= 3 && $decimal !== $this->decimal);
			if ($group) {
				[$decimal, $other] = ['', $decimal];
			}
			$whole = $decimal === '' ? $digits : substr($digits, 0, $last);
			if (str_contains($whole, $other) && preg_match('/^\d{1,3}(?:' . preg_quote($other, '/') . '\d{3})+$/', $whole) !== 1) {
				return null;
			}
			$digits = str_replace($other, '', $whole) . ($decimal === '' ? '' : '.' . substr($digits, $last + 1));
		}
		// Führende Nullen gehören zu Nummern, mehr als 15 Stellen kann Excel nicht genau speichern.
		return preg_match('/^(?:0|[1-9]\d*)(?:\.\d+)?$/', $digits) === 1 && strlen(str_replace('.', '', $digits)) <= 15 ? $digits : null;
	}

	private function style(string $format, bool $bold, bool $wrap): int {
		if ($format !== 'General') {
			$this->formats[$format] ??= 164 + count($this->formats); // eigene Formate beginnen bei 164
		}
		$id = $format === 'General' ? 0 : $this->formats[$format];
		$xml = '<xf numFmtId="' . $id . '" fontId="' . (int)$bold . '" fillId="0" borderId="0" xfId="0"' . ($id > 0 ? ' applyNumberFormat="1"' : '') . ($bold ? ' applyFont="1"' : '')
			. ($wrap ? ' applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>' : '/>');
		return $this->styles[$xml] ??= count($this->styles);
	}

	private function stylesheet(): string {
		$formats = '';
		foreach ($this->formats as $code => $id) {
			$formats .= '<numFmt numFmtId="' . $id . '" formatCode="' . self::escape($code) . '"/>';
		}
		$font = '<sz val="11"/><name val="Calibri"/><family val="2"/></font>';
		return '<styleSheet xmlns="' . self::MAIN . '">' . ($formats === '' ? '' : '<numFmts count="' . count($this->formats) . '">' . $formats . '</numFmts>')
			. '<fonts count="2"><font>' . $font . '<font><b/>' . $font . '</fonts>'
			. '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="' . count($this->styles) . '">' . implode('', array_keys($this->styles)) . '</cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
	}

	private static function column(int $index): string {
		for ($name = '', $index++; $index > 0; $index = intdiv($index - 1, 26)) {
			$name = chr(65 + ($index - 1) % 26) . $name;
		}
		return $name;
	}

	private static function escape(string $text): string {
		return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES);
	}
}
