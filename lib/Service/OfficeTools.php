<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Service;

/** Gemeinsames von DocxWriter und XlsxWriter: Markdown lesen und Dateien packen */
class OfficeTools {
	public static function read(string $markdown): \DOMElement {
		require_once __DIR__ . '/../../vendor/autoload.php';
		$html = (new \Parsedown())->setSafeMode(true)->text(self::clean($markdown));
		// In Tabellen ist <br> der einzige Weg zu einem Umbruch, alles andere HTML bleibt Text.
		$html = (string)preg_replace_callback('#<(t[dh])\b[^>]*>.*?</\1>#s', static fn (array $m): string => (string)preg_replace('#&lt;br\s*/?&gt;#i', '<br>', $m[0]), $html);
		$document = new \DOMDocument();
		$errors = libxml_use_internal_errors(true);
		$document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($errors);
		return $document->getElementsByTagName('body')->item(0) ?? $document->createElement('body');
	}

	/** Zeichen, die in XML verboten sind, machen die Datei unlesbar. */
	public static function clean(string $text): string {
		return (string)preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8'));
	}

	/** @param array<string, string> $files Name => XML */
	public static function zip(array $files): string {
		$path = tempnam(sys_get_temp_dir(), 'ai_sidekick');
		try {
			$zip = new \ZipArchive();
			if ($path === false || $zip->open($path, \ZipArchive::OVERWRITE) !== true) {
				throw new \RuntimeException('Temporäre Datei konnte nicht angelegt werden');
			}
			foreach ($files as $name => $content) {
				$zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . $content);
			}
			$zip->close();
			return (string)file_get_contents($path);
		} finally {
			@unlink((string)$path);
		}
	}
}
