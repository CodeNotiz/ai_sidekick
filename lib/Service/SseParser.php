<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Service;

/** Zerlegt Server-Sent Events, auch wenn sie mitten in der Zeile getrennt ankommen. */
class SseParser {
	private string $buffer = '';

	/** @return list<array> */
	public function feed(string $bytes): array {
		$this->buffer .= $bytes;
		$events = [];
		while (($pos = strpos($this->buffer, "\n")) !== false) {
			$line = rtrim(substr($this->buffer, 0, $pos), "\r");
			$this->buffer = substr($this->buffer, $pos + 1);
			$this->parse($line, $events);
		}
		return $events;
	}

	/** @return list<array> */
	public function finish(): array {
		$events = [];
		$this->parse(trim($this->buffer), $events);
		$this->buffer = '';
		return $events;
	}

	private function parse(string $line, array &$events): void {
		if (!str_starts_with($line, 'data:')) {
			return;
		}
		$data = json_decode(trim(substr($line, 5)), true);
		if (is_array($data)) {
			$events[] = $data;
		}
	}
}
