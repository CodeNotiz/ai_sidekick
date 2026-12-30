<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Service;

use OCP\AppFramework\Http;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IFilenameValidator;
use OCP\Files\InvalidPathException;
use OCP\Files\IRootFolder;
use OCP\Files\NotPermittedException;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\Image;
use Psr\Log\LoggerInterface;

/** Liest Anhänge aus dem Bereich des Nutzers und speichert Ergebnisse dort. */
class FileService {
	public const MAX_FILES = 10;
	/** Formate, in denen Texte gespeichert werden können */
	public const WRITABLE = ['md', 'txt', 'csv', 'docx', 'xlsx'];
	private const MAX_BYTES = 25 * 1024 * 1024;
	private const MAX_CHARS = 300_000;
	private const MAX_XML = 60 * 1024 * 1024;
	private const IMAGE_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
	private const TEXT_TYPES = [
		'application/json', 'application/xml', 'application/javascript', 'application/x-php', 'application/yaml',
		'application/x-yaml', 'application/toml', 'application/sql', 'application/x-sh', 'application/x-shellscript',
		'application/x-tex', 'application/x-perl', 'application/x-httpd-php', 'message/rfc822',
	];

	public function __construct(
		private IRootFolder $root,
		private IDateTimeZone $timeZone,
		private IL10N $l,
		private AiTagService $aiTag,
		private LoggerInterface $logger,
		private IFilenameValidator $names,
		private DocxWriter $docx,
		private XlsxWriter $xlsx,
	) {
	}

	/**
	 * @param list<int> $fileIds
	 * @return array{attachments:list<array>, text:string}
	 */
	public function readAttachments(string $userId, array $fileIds): array {
		$fileIds = array_values(array_unique(array_map('intval', $fileIds)));
		if (count($fileIds) > self::MAX_FILES) {
			throw new AppException($this->l->t('No more than %s files at a time.', [self::MAX_FILES]));
		}
		$attachments = [];
		$text = '';
		foreach ($fileIds as $id) {
			$file = $this->file($userId, $id);
			$mime = strtolower($file->getMimeType());
			$info = ['fileId' => $id, 'name' => $file->getName(), 'mime' => $mime, 'truncated' => false];
			if (!isset(self::IMAGE_TYPES[$mime])) {
				$content = $this->extract($file, $mime);
				if (mb_strlen($content) > self::MAX_CHARS) {
					$content = mb_substr($content, 0, self::MAX_CHARS);
					$info['truncated'] = true;
				}
				$text .= '<file name="' . htmlspecialchars($file->getName()) . '"' . ($info['truncated'] ? ' truncated="yes"' : '') . ">\n"
					. $content . "\n</file>\n\n";
			}
			$attachments[] = $info;
		}
		return ['attachments' => $attachments, 'text' => $text];
	}

	/** @return array{name:string, text:string} Text einer Datei, mit denselben Regeln wie bei Anhängen */
	public function readText(string $userId, int $fileId): array {
		$file = $this->file($userId, $fileId);
		return ['name' => $file->getName(), 'text' => $this->extract($file, strtolower($file->getMimeType()))];
	}

	public static function isImage(string $mime): bool {
		return isset(self::IMAGE_TYPES[$mime]);
	}

	/** Bild als Data-URL, große Bilder verkleinert. Null, wenn es nicht mehr da ist. */
	public function imageDataUrl(string $userId, int $fileId): ?string {
		try {
			$file = $this->file($userId, $fileId);
		} catch (AppException) {
			return null;
		}
		$mime = strtolower($file->getMimeType());
		$data = $file->getContent();
		$size = @getimagesizefromstring($data);
		if ($size !== false && max($size[0], $size[1]) > 2048 && $size[0] * $size[1] <= 50_000_000) {
			$image = new Image();
			if ($image->loadFromData($data) && $image->resize(2048)) {
				$data = $image->data() ?? $data;
				$mime = $image->dataMimeType() ?? $mime;
			}
		}
		return 'data:' . $mime . ';base64,' . base64_encode($data);
	}

	/** @return array{fileId:int, name:string, path:string} */
	public function saveText(string $userId, string $folder, string $name, string $content, string $format = 'md'): array {
		if (!in_array($format, self::WRITABLE, true) || trim($content) === '') {
			throw new AppException($this->l->t('Invalid input.'));
		}
		return $this->create($userId, $folder . '/' . self::slug($name, $this->l->t('Text')) . '.' . $format, $content);
	}

	/**
	 * Prüft Namen und Ordner für eine neue Datei. Der Ordner wird erst beim Speichern angelegt.
	 *
	 * @return string vollständiger Pfad
	 * @throws AppException für das Modell
	 */
	public function newPath(string $folder, string $name): string {
		if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::WRITABLE, true) || pathinfo($name, PATHINFO_FILENAME) === '') {
			throw new AppException('name must end in one of: .' . implode(', .', self::WRITABLE));
		}
		$parts = [...array_filter(explode('/', $folder), static fn (string $part): bool => $part !== ''), $name];
		foreach ($parts as $part) {
			try {
				$this->names->validateFilename($part);
			} catch (InvalidPathException $e) {
				throw new AppException('The name "' . $part . '" is not allowed. ' . $e->getMessage());
			}
		}
		return '/' . implode('/', $parts);
	}

	/** @return array{fileId:int, name:string, path:string} neue Datei, Vorhandenes wird nie überschrieben */
	public function create(string $userId, string $path, string $content): array {
		$parts = explode('/', trim($path, '/'));
		$name = array_pop($parts);
		$content = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
			'docx' => $this->docx->fromMarkdown($content),
			'xlsx' => $this->xlsx->fromText($content, $this->l->getLocaleCode()),
			default => $content,
		};
		return $this->save($parts === [] ? $this->root->getUserFolder($userId) : $this->folder($userId, implode('/', $parts)), $name, $content, $userId);
	}

	/** @return array{fileId:int, name:string, path:string} */
	public function saveImage(string $userId, string $folder, string $prompt, string $bytes): array {
		$mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
		if (!is_string($mime) || !isset(self::IMAGE_TYPES[$mime])) {
			throw new AppException($this->l->t('The model did not return an image.'), Http::STATUS_BAD_GATEWAY);
		}
		$name = (new \DateTimeImmutable('now', $this->timeZone->getTimeZone()))->format('Y-m-d') . ' ' . self::slug($prompt, 'AI') . '.' . self::IMAGE_TYPES[$mime];
		$file = $this->save($this->folder($userId, $folder), $name, $bytes, $userId);
		try {
			$this->aiTag->assign($file['fileId']);
		} catch (\Throwable $e) {
			// Ohne Schlagwort ist das Bild trotzdem gespeichert.
			$this->logger->warning('KI-Schlagwort konnte nicht gesetzt werden', ['exception' => $e, 'app' => 'ai_sidekick']);
		}
		return $file;
	}

	public function folderExists(string $userId, string $path): bool {
		$home = $this->root->getUserFolder($userId);
		return $home->nodeExists($path) && $home->get($path) instanceof Folder;
	}

	/** Die neuesten Bilder aus dem Bilderordner. */
	public function listImages(string $userId, string $folder): array {
		$home = $this->root->getUserFolder($userId);
		if (!$home->nodeExists($folder)) {
			return [];
		}
		$dir = $home->get($folder);
		if (!$dir instanceof Folder) {
			return [];
		}
		$files = array_filter($dir->getDirectoryListing(), static fn ($n) => $n instanceof File && self::isImage($n->getMimeType()));
		usort($files, static fn ($a, $b) => [$b->getMTime(), $b->getId()] <=> [$a->getMTime(), $a->getId()]);
		return array_map(static fn (File $f) => ['fileId' => $f->getId(), 'name' => $f->getName()], array_slice($files, 0, 60));
	}

	private function file(string $userId, int $id): File {
		$node = $this->root->getUserFolder($userId)->getFirstNodeById($id);
		if (!$node instanceof File || !$node->isReadable()) {
			throw new AppException($this->l->t('Not found.'), Http::STATUS_NOT_FOUND);
		}
		// Freigaben ohne Download-Recht dürfen auch nicht an einen fremden Dienst gehen.
		$storage = $node->getStorage();
		if ($storage->instanceOfStorage(\OCP\Files\Storage\ISharedStorage::class)) {
			/** @var \OCP\Files\Storage\ISharedStorage $storage */
			if ($storage->getShare()->getAttributes()?->getAttribute('permissions', 'download') === false) {
				throw new AppException($this->l->t('Downloading %s is not allowed.', [$node->getName()]), Http::STATUS_FORBIDDEN);
			}
		}
		if ($node->getSize() > self::MAX_BYTES) {
			throw new AppException($this->l->t('%s is larger than 25 MB.', [$node->getName()]));
		}
		return $node;
	}

	private function extract(File $file, string $mime): string {
		$name = $file->getName();
		$extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		try {
			$text = match (true) {
				$mime === 'application/pdf' => $this->pdf($file->getContent()),
				in_array($extension, ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'], true) => $this->office($file->getContent(), $extension),
				str_starts_with($mime, 'text/') || in_array($mime, self::TEXT_TYPES, true) => $this->plain($file->getContent()),
				default => throw new AppException($this->l->t('File type not supported: %s', [$name])),
			};
		} catch (AppException $e) {
			throw $e;
		} catch (\Throwable) {
			throw new AppException($this->l->t('%s cannot be read. It may be damaged or protected.', [$name]));
		}
		$text = trim($text);
		if ($text === '') {
			throw new AppException($this->l->t('No readable text in %s. Scanned documents need text recognition first.', [$name]));
		}
		return $text;
	}

	private function plain(string $data): string {
		if (!mb_check_encoding($data, 'UTF-8')) {
			$data = mb_convert_encoding($data, 'UTF-8', 'Windows-1252');
		}
		return str_replace("\0", '', $data);
	}

	private function pdf(string $data): string {
		require_once __DIR__ . '/../../vendor/autoload.php';
		$config = new \Smalot\PdfParser\Config();
		$config->setRetainImageContent(false);
		$config->setDecodeMemoryLimit(self::MAX_XML);
		return mb_scrub((new \Smalot\PdfParser\Parser([], $config))->parseContent($data)->getText(), 'UTF-8');
	}

	private function office(string $data, string $type): string {
		$path = tempnam(sys_get_temp_dir(), 'ai_sidekick');
		$zip = new \ZipArchive();
		try {
			file_put_contents($path, $data);
			if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
				throw new \RuntimeException('Kein ZIP-Archiv');
			}
			return match ($type) {
				'docx' => $this->xmlText($this->entry($zip, 'word/document.xml'), ['t'], ['p', 'br'], ['tab', 'tc']),
				'pptx' => $this->slides($zip),
				'xlsx' => $this->sheets($zip),
				default => $this->xmlText($this->entry($zip, 'content.xml'), null, ['p', 'h', 'line-break', 'table-row'], ['tab', 'table-cell']),
			};
		} finally {
			@$zip->close();
			@unlink($path);
		}
	}

	private function entry(\ZipArchive $zip, string $name): string {
		$stat = $zip->statName($name);
		if ($stat === false || $stat['size'] > self::MAX_XML) {
			throw new \RuntimeException('Eintrag fehlt oder ist zu groß: ' . $name);
		}
		return (string)$zip->getFromName($name, self::MAX_XML);
	}

	/**
	 * @param ?list<string> $textTags nur Text in diesen Elementen, null = überall
	 */
	private function xmlText(string $xml, ?array $textTags, array $lineTags, array $tabTags): string {
		$reader = \XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$out = '';
		$open = [];
		while ($reader->read()) {
			$name = $reader->localName;
			switch ($reader->nodeType) {
				case \XMLReader::ELEMENT:
					if ($reader->isEmptyElement) {
						$out .= in_array($name, $lineTags, true) ? "\n" : (in_array($name, $tabTags, true) ? "\t" : ($name === 's' ? ' ' : ''));
					} else {
						$open[] = $name;
					}
					break;
				case \XMLReader::END_ELEMENT:
					array_pop($open);
					$out .= in_array($name, $lineTags, true) ? "\n" : (in_array($name, $tabTags, true) ? "\t" : '');
					break;
				case \XMLReader::TEXT:
				case \XMLReader::CDATA:
				case \XMLReader::SIGNIFICANT_WHITESPACE:
					if ($textTags === null || in_array(end($open), $textTags, true)) {
						$out .= $reader->value;
					}
			}
		}
		// Absatzende in einer Tabellenzelle soll die Zeile nicht umbrechen.
		$out = str_replace("\n\t", "\t", $out);
		return (string)preg_replace("/\n{3,}/", "\n\n", $out);
	}

	private function slides(\ZipArchive $zip): string {
		$out = '';
		for ($i = 1; $zip->locateName("ppt/slides/slide$i.xml") !== false; $i++) {
			$out .= "Slide $i\n" . $this->xmlText($this->entry($zip, "ppt/slides/slide$i.xml"), ['t'], ['p', 'br'], ['tab']) . "\n";
		}
		return $out;
	}

	private function sheets(\ZipArchive $zip): string {
		$strings = [];
		if ($zip->locateName('xl/sharedStrings.xml') !== false) {
			foreach ($this->xml($this->entry($zip, 'xl/sharedStrings.xml'))->xpath('//*[local-name()="si"]') ?: [] as $si) {
				$strings[] = implode('', array_map('strval', $si->xpath('.//*[local-name()="t"]') ?: []));
			}
		}
		$out = '';
		for ($i = 1; $zip->locateName("xl/worksheets/sheet$i.xml") !== false; $i++) {
			$out .= "Sheet $i\n";
			foreach ($this->xml($this->entry($zip, "xl/worksheets/sheet$i.xml"))->xpath('//*[local-name()="row"]') ?: [] as $row) {
				$cells = [];
				foreach ($row->xpath('*[local-name()="c"]') ?: [] as $cell) {
					// Leere Zellen fehlen in der Datei, die Spalte steht in der Zelladresse.
					$column = 0;
					foreach (str_split((string)preg_replace('/\d/', '', (string)$cell['r'])) as $char) {
						$column = $column * 26 + ord($char) - 64;
					}
					while (count($cells) < min($column, 1000) - 1) {
						$cells[] = '';
					}
					$value = (string)(($cell->xpath('*[local-name()="v"]') ?: [''])[0]);
					$cells[] = match ((string)$cell['t']) {
						's' => $strings[(int)$value] ?? '',
						'inlineStr' => implode('', array_map('strval', $cell->xpath('.//*[local-name()="t"]') ?: [])),
						default => $value,
					};
				}
				$out .= implode("\t", $cells) . "\n";
			}
			$out .= "\n";
		}
		return $out;
	}

	private function xml(string $xml): \SimpleXMLElement {
		$element = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		if ($element === false) {
			throw new \RuntimeException('Ungültiges XML');
		}
		return $element;
	}

	private function folder(string $userId, string $path): Folder {
		$node = $this->root->getUserFolder($userId);
		foreach (explode('/', $path) as $part) {
			try {
				$node = $node->nodeExists($part) ? $node->get($part) : $node->newFolder($part);
			} catch (NotPermittedException) {
				throw new AppException($this->l->t('Cannot write to the folder %s.', [$path]), Http::STATUS_FORBIDDEN);
			}
			if (!$node instanceof Folder) {
				throw new AppException($this->l->t('Cannot write to the folder %s.', [$path]));
			}
		}
		return $node;
	}

	private function save(Folder $folder, string $name, string $content, string $userId): array {
		try {
			$file = $folder->newFile($folder->getNonExistingName($name), $content);
		} catch (\OCP\Files\NotEnoughSpaceException) {
			throw new AppException($this->l->t('Not enough storage space.'), Http::STATUS_INSUFFICIENT_STORAGE);
		} catch (NotPermittedException) {
			throw new AppException($this->l->t('Cannot write to the folder %s.', [$folder->getName()]), Http::STATUS_FORBIDDEN);
		}
		return [
			'fileId' => $file->getId(),
			'name' => $file->getName(),
			'path' => (string)$this->root->getUserFolder($userId)->getRelativePath($file->getPath()),
		];
	}

	private static function slug(string $text, string $fallback): string {
		$slug = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
		return trim(mb_substr($slug, 0, 50)) ?: $fallback;
	}
}
