<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Service;

use OCA\MammouthAssistant\AppInfo\Application;
use OCP\AppFramework\Http;
use OCP\Config\IUserConfig;
use OCP\IL10N;
use OCP\Security\ICrypto;

class SettingsService {
	public const DEFAULT_CHAT_MODEL = 'mammouth-recommended';
	public const DEFAULT_IMAGE_MODEL = 'gpt-image-2';
	public const DEFAULT_FOLDER = 'Mammouth';
	public const DEFAULT_MAX_TOKENS = 8192;

	public function __construct(
		private IUserConfig $config,
		private ICrypto $crypto,
		private IL10N $l,
		private FileService $files,
	) {
	}

	public function getKey(string $userId): string {
		$key = $this->readKey($userId);
		if ($key === '') {
			throw new AppException($this->l->t('Please enter your Mammouth API key in the settings first.'), Http::STATUS_PRECONDITION_FAILED);
		}
		return $key;
	}

	public function setKey(string $userId, string $key): void {
		if ($key === '') {
			$this->config->deleteUserConfig($userId, Application::APP_ID, 'api_key');
			return;
		}
		// Selbst verschlüsseln: FLAG_SENSITIVE allein ließ den Wert in Nextcloud 35.0.3
		// im Klartext in der Datenbank stehen.
		$this->config->setValueString($userId, Application::APP_ID, 'api_key', $this->crypto->encrypt($key), false, IUserConfig::FLAG_SENSITIVE);
	}

	public function chatModel(string $userId): string {
		return $this->get($userId, 'chat_model', self::DEFAULT_CHAT_MODEL);
	}

	public function maxTokens(string $userId): int {
		return (int)$this->get($userId, 'max_tokens', (string)self::DEFAULT_MAX_TOKENS);
	}

	public function instructions(string $userId): string {
		return $this->get($userId, 'instructions', '');
	}

	public function folder(string $userId): string {
		return $this->get($userId, 'folder', self::DEFAULT_FOLDER);
	}

	/**
	 * Der Unterordner heißt in der Sprache des Nutzers und bleibt danach so,
	 * auch wenn er die Sprache wechselt. Version 1.0.0 nannte ihn immer „Bilder“.
	 */
	public function imageFolder(string $userId): string {
		$name = $this->get($userId, 'image_folder', '');
		if ($name === '') {
			$name = $this->files->folderExists($userId, $this->folder($userId) . '/Bilder')
				? 'Bilder'
				: (trim(str_replace(['/', '\\'], ' ', $this->l->t('Images'))) ?: 'Images');
			$this->set($userId, 'image_folder', $name);
		}
		return $this->folder($userId) . '/' . $name;
	}

	/** Alles für die Oberfläche. Vom Schlüssel gehen nur die letzten vier Zeichen hinaus. */
	public function export(string $userId): array {
		$key = $this->readKey($userId);
		return [
			'hasKey' => $key !== '',
			'keyHint' => strlen($key) >= 12 ? substr($key, -4) : '',
			'chatModel' => $this->chatModel($userId),
			'imageModel' => $this->get($userId, 'image_model', self::DEFAULT_IMAGE_MODEL),
			'maxTokens' => $this->maxTokens($userId),
			'instructions' => $this->instructions($userId),
			'folder' => $this->folder($userId),
			'imageFolder' => $this->imageFolder($userId),
		];
	}

	public function update(string $userId, array $values): void {
		foreach (['chatModel' => 'chat_model', 'imageModel' => 'image_model'] as $name => $key) {
			if (isset($values[$name])) {
				$this->set($userId, $key, $this->modelId((string)$values[$name]));
			}
		}
		if (isset($values['maxTokens'])) {
			$max = (int)$values['maxTokens'];
			if ($max < 256 || $max > 128000) {
				throw new AppException($this->l->t('Invalid input.'));
			}
			$this->set($userId, 'max_tokens', (string)$max);
		}
		if (isset($values['instructions'])) {
			$text = trim((string)$values['instructions']);
			if (mb_strlen($text) > 8000) {
				throw new AppException($this->l->t('The text is too long.'));
			}
			$this->set($userId, 'instructions', $text);
		}
		if (isset($values['folder'])) {
			$folder = trim((string)$values['folder'], "/ \t\n");
			if ($folder === '' || strlen($folder) > 200 || in_array('..', explode('/', $folder), true)) {
				throw new AppException($this->l->t('Invalid input.'));
			}
			$this->set($userId, 'folder', $folder);
		}
	}

	public function modelId(string $model): string {
		$model = trim($model);
		if (preg_match('#^[\w.:/+-]{1,128}$#', $model) !== 1) {
			throw new AppException($this->l->t('Invalid input.'));
		}
		return $model;
	}

	private function readKey(string $userId): string {
		$stored = $this->config->getValueString($userId, Application::APP_ID, 'api_key', '');
		if ($stored === '') {
			return '';
		}
		try {
			return $this->crypto->decrypt($stored);
		} catch (\Throwable) {
			// Zum Beispiel nach einem Umzug mit neuem „secret“: Schlüssel neu eingeben lassen.
			return '';
		}
	}

	private function get(string $userId, string $key, string $default): string {
		$value = $this->config->getValueString($userId, Application::APP_ID, $key, '');
		return $value === '' ? $default : $value;
	}

	private function set(string $userId, string $key, string $value): void {
		$this->config->setValueString($userId, Application::APP_ID, $key, $value);
	}
}
