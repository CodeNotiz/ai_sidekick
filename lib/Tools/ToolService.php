<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Tools;

use OCA\AiSidekick\Service\AdminConfig;
use OCA\AiSidekick\Service\AppException;
use OCP\AppFramework\Http;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/** Verbindet die Werkzeugquellen mit dem Chat. */
class ToolService {
	private const WAITING = 'Nothing has been changed yet. The app shows the user all details with buttons to confirm or decline. '
		. 'Say briefly that it is ready for confirmation. Do not claim that it has been done and do not call the tool again.';

	/** @var list<ToolSource> */
	private array $sources;

	public function __construct(
		private AdminConfig $admin,
		private LoggerInterface $logger,
		private IL10N $l,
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
				if ($this->isAllowed($source, $tool)) {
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
	 * @return array{step:?array{name:string, detail:string, ok:bool}, proposal:?Proposal, content:string}
	 */
	public function run(string $userId, array $sources, string $name, string $arguments, \DateTimeZone $zone): array {
		$step = ['name' => $name, 'detail' => '', 'ok' => false];
		$result = ['error' => 'Unknown tool.'];
		$proposal = null;
		foreach ($sources as $source) {
			foreach ($source->getTools($userId) as $tool) {
				if ($tool->name !== $name || !$this->isAllowed($source, $tool)) {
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
					if (!$tool->readOnly && $source instanceof ActionSource) {
						$proposal = $source->prepare($userId, $name, $values, $zone);
						$result = ['status' => 'waiting for confirmation', 'note' => self::WAITING];
						break 2;
					}
					$result = $source->call($userId, $name, $values, $zone);
					$step['ok'] = true;
					if ($step['detail'] === '' && is_string($result['name'] ?? null)) {
						$step['detail'] = $result['name']; // gelesene Datei
					}
				} catch (AppException $e) {
					$result = ['error' => $e->getMessage()];
				} catch (\Throwable $e) {
					$this->logger->error('Werkzeug ' . $name . ' ist fehlgeschlagen', ['exception' => $e, 'app' => 'ai_sidekick']);
					$result = ['error' => 'The tool failed.'];
				}
				break 2;
			}
		}
		return ['step' => $proposal === null ? $step : null, 'proposal' => $proposal, 'content' => json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)];
	}

	/** Führt eine Änderung aus, die der Nutzer bestätigt hat. */
	public function execute(string $userId, string $name, array $data): array {
		foreach ($this->sources($userId) as $source) {
			foreach ($source->getTools($userId) as $tool) {
				if ($tool->name === $name && !$tool->readOnly && $source instanceof ActionSource && $this->isAllowed($source, $tool)) {
					return $source->execute($userId, $name, $data);
				}
			}
		}
		throw new AppException($this->l->t('This feature has been disabled by the administration.'), Http::STATUS_FORBIDDEN);
	}

	/** Verändernde Werkzeuge gibt es nur, wenn die Quelle die Bestätigung unterstützt. */
	private function isAllowed(ToolSource $source, Tool $tool): bool {
		return $tool->readOnly || ($source instanceof ActionSource && $this->admin->isOn('actions'));
	}
}
