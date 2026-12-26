<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Service;

use OCA\MammouthAssistant\AppInfo\Application;
use OCP\AppFramework\Http;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IL10N;

/** Welche Modelle es gibt und wofür sie taugen. */
class ModelService {
	private const CHAT_MODES = ['chat', 'completion', 'responses'];

	public function __construct(
		private MammouthClient $client,
		private AdminConfig $admin,
		private ICacheFactory $cache,
		private IL10N $l,
	) {
	}

	/** @return array{chat:list<string>, image:list<string>} nur, was die Administration erlaubt */
	public function forUser(string $userId, string $key): array {
		$ids = $this->cache('models')->get($userId);
		if (!is_array($ids)) {
			$ids = $this->client->models($key);
			$this->cache('models')->set($userId, $ids, 3600);
		}
		$lists = $this->sort($ids, $this->modes());
		foreach ($lists as $type => $list) {
			$lists[$type] = array_values(array_filter($list, fn (string $id): bool => $this->admin->isModelAllowed($type, $id)));
		}
		return $lists;
	}

	/** @return array{chat:list<string>, image:list<string>} alle Modelle, ohne API-Schlüssel */
	public function all(): array {
		$modes = $this->modes();
		if ($modes === []) {
			throw new AppException($this->l->t('Mammouth is currently unavailable.'), Http::STATUS_BAD_GATEWAY);
		}
		return $this->sort(array_map(strval(...), array_keys($modes)), $modes);
	}

	public function forget(string $userId): void {
		$this->cache('models')->remove($userId);
	}

	/** Die Angaben von Mammouth sind eine Ergänzung. Fehlen sie, entscheidet allein der Name. */
	private function modes(): array {
		$modes = $this->cache('modes')->get('all');
		if (!is_array($modes)) {
			try {
				$modes = $this->client->modelModes();
			} catch (AppException) {
				$modes = [];
			}
			$this->cache('modes')->set('all', $modes, $modes === [] ? 300 : 3600);
		}
		return $modes;
	}

	private function sort(array $ids, array $modes): array {
		$lists = ['chat' => [], 'image' => []];
		foreach ($ids as $id) {
			$type = self::type($id, $modes[$id] ?? '');
			if ($type !== null) {
				$lists[$type][] = $id;
			}
		}
		return $lists;
	}

	/**
	 * Mammouth nennt die Art nur bei einem Teil der Modelle. Ohne Angabe zählt der Name.
	 * Embedding- und Entscheidungsmodelle schreiben keinen Text und ergeben null.
	 */
	private static function type(string $id, string $mode): ?string {
		if ($mode === 'image_generation' || (($mode === '' || in_array($mode, self::CHAT_MODES, true)) && preg_match('/image|banana/i', $id) === 1)) {
			return 'image';
		}
		if ($mode !== '') {
			return in_array($mode, self::CHAT_MODES, true) ? 'chat' : null;
		}
		return preg_match('/embedding|decider|decision|^(bison|clef|jev|d\d)([.-]|$)/i', $id) === 1 ? null : 'chat';
	}

	private function cache(string $name): ICache {
		return $this->cache->createDistributed(Application::APP_ID . '-' . $name);
	}
}
