<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Tools;

use OCA\MammouthAssistant\Service\AdminConfig;
use OCA\MammouthAssistant\Service\AppException;
use Psr\Log\LoggerInterface;

/** Verbindet die Werkzeugquellen mit dem Chat. */
class ToolService {
	/** @var list<ToolSource> */
	private array $sources;

	public function __construct(
		private AdminConfig $admin,
		private LoggerInterface $logger,
		CalendarTools $calendar,
		ContactTools $contacts,
		FileTools $files,
	) {
		// Weitere Quellen wie MCP-Server kommen hier dazu.
		$this->sources = [$calendar, $contacts, $files];
	}

	/** @return array<string, ToolSource> verfügbare Quellen nach Kennung, auf Wunsch nur die genannten */
	public function sources(string $userId, ?array $only = null): array {
		$found = [];
		foreach ($this->admin->isOn('tools') ? $this->sources : [] as $source) {
			if (($only === null || in_array($source->getId(), $only, true)) && $source->isAvailable($userId)) {
				$found[$source->getId()] = $source;
			}
		}
		return $found;
	}

	/**
	 * @param array<string, ToolSource> $sources
	 * @return list<array> Werkzeugliste im Format der Chat-Schnittstelle
	 */
	public function definitions(string $userId, array $sources): array {
		$list = [];
		foreach ($sources as $source) {
			foreach ($source->getTools($userId) as $tool) {
				if ($this->mayRun($tool)) {
					$list[] = ['type' => 'function', 'function' => [
						'name' => $tool->name,
						'description' => $tool->description,
						'parameters' => $tool->schema,
					]];
				}
			}
		}
		return $list;
	}

	/**
	 * Fehler gehen als Ergebnis an das Modell, damit es darauf reagieren kann.
	 *
	 * @param array<string, ToolSource> $sources
	 * @return array{step:array{name:string, detail:string, ok:bool}, content:string}
	 */
	public function run(string $userId, array $sources, string $name, string $arguments, \DateTimeZone $zone): array {
		$step = ['name' => $name, 'detail' => '', 'ok' => false];
		$result = ['error' => 'Unknown tool.'];
		foreach ($sources as $source) {
			foreach ($source->getTools($userId) as $tool) {
				if ($tool->name !== $name || !$this->mayRun($tool)) {
					continue;
				}
				$step['name'] = $source->getName();
				$values = trim($arguments) === '' ? [] : json_decode($arguments, true);
				if (!is_array($values)) {
					$result = ['error' => 'The arguments are not valid JSON.'];
					break 2;
				}
				$step['detail'] = mb_substr($source->describe($name, $values), 0, 200);
				try {
					$result = $source->call($userId, $name, $values, $zone);
					$step['ok'] = true;
					if ($step['detail'] === '' && is_string($result['name'] ?? null)) {
						$step['detail'] = $result['name']; // gelesene Datei
					}
				} catch (AppException $e) {
					$result = ['error' => $e->getMessage()];
				} catch (\Throwable $e) {
					$this->logger->error('Werkzeug ' . $name . ' ist fehlgeschlagen', ['exception' => $e, 'app' => 'mammouth_assistant']);
					$result = ['error' => 'The tool failed.'];
				}
				break 2;
			}
		}
		return ['step' => $step, 'content' => json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)];
	}

	/**
	 * Nur lesende Werkzeuge laufen ohne Rückfrage. Verändernde bleiben gesperrt,
	 * solange der Nutzer sie im Chat nicht einzeln bestätigen kann.
	 */
	private function mayRun(Tool $tool): bool {
		return $tool->readOnly;
	}
}
