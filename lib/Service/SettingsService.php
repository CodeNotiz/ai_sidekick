<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Service;

use OCA\MammouthAssistant\AppInfo\Application;
use OCA\MammouthAssistant\Tools\ToolService;
use OCA\MammouthAssistant\Tools\ToolSource;
use OCP\AppFramework\Http;
use OCP\Config\IUserConfig;
use OCP\IL10N;
use OCP\Security\ICrypto;

class SettingsService {
	public function __construct(
		private IUserConfig $config,
		private ICrypto $crypto,
		private IL10N $l,
		private FileService $files,
		private AdminConfig $admin,
		private ToolService $tools,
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
		return $this->allowedOr('chat', $this->get($userId, 'chat_model', ''), $this->admin->text('chatModel'));
	}

	public function imageModel(string $userId): string {
		return $this->allowedOr('image', $this->get($userId, 'image_model', ''), $this->admin->text('imageModel'));
	}

	public function allowedOr(string $type, string $model, string $default): string {
		return $model !== '' && $this->admin->isModelAllowed($type, $model) ? $model : $default;
	}

	public function requireFeature(string $name): void {
		$this->admin->requireFeature($name);
	}

	/** Prüft auch auf dem Server, nicht nur über die Auswahlliste. */
	public function requireModel(string $type, string $model): string {
		$model = $this->admin->modelId($model);
		if (!$this->admin->isModelAllowed($type, $model)) {
			throw new AppException($this->l->t('This model is not available.'), Http::STATUS_FORBIDDEN);
		}
		return $model;
	}

	public function maxTokens(string $userId): int {
		return (int)$this->get($userId, 'max_tokens', (string)$this->admin->number('maxTokens'));
	}

	public function instructions(string $userId): string {
		return $this->get($userId, 'instructions', '');
	}

	public function folder(string $userId): string {
		return $this->get($userId, 'folder', $this->admin->text('folder'));
	}

	/** @return array{own:list<array>, shared:list<array>} */
	public function templates(string $userId): array {
		return [
			'own' => $this->config->getValueArray($userId, Application::APP_ID, 'templates', [], lazy: true),
			'shared' => $this->admin->templates(),
		];
	}

	public function setTemplates(string $userId, array $templates): void {
		$this->config->setValueArray($userId, Application::APP_ID, 'templates', $this->admin->cleanTemplates($templates), lazy: true);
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
			'imageModel' => $this->imageModel($userId),
			'maxTokens' => $this->maxTokens($userId),
			'instructions' => $this->instructions($userId),
			'folder' => $this->folder($userId),
			'imageFolder' => $this->imageFolder($userId),
			'features' => $this->admin->features(),
			'sources' => array_keys($this->tools->sources($userId, $this->config->getValueArray($userId, Application::APP_ID, 'tool_sources', []))),
			'allSources' => array_values(array_map(static fn (ToolSource $source): array => ['id' => $source->getId(), 'name' => $source->getName()], $this->tools->sources($userId))),
		];
	}

	public function update(string $userId, array $values): void {
		$clean = [];
		foreach (['chatModel' => 'chat_model', 'imageModel' => 'image_model'] as $name => $key) {
			if (isset($values[$name])) {
				$clean[$key] = [$this->requireModel($name === 'imageModel' ? 'image' : 'chat', (string)$values[$name]), $this->admin->text($name)];
			}
		}
		if (isset($values['maxTokens'])) {
			$clean['max_tokens'] = [(string)$this->admin->maxTokens((int)$values['maxTokens']), (string)$this->admin->number('maxTokens')];
		}
		if (isset($values['folder'])) {
			$clean['folder'] = [$this->admin->folder((string)$values['folder']), $this->admin->text('folder')];
		}
		if (isset($values['instructions']) && $this->admin->isOn('userInstructions')) {
			$clean['instructions'] = [$this->admin->instructionText((string)$values['instructions']), ''];
		}
		if (is_array($values['sources'] ?? null)) {
			$this->config->setValueArray($userId, Application::APP_ID, 'tool_sources', array_keys($this->tools->sources($userId, $values['sources'])));
		}
		foreach ($clean as $key => [$value, $default]) {
			// Entspricht der Wert der Vorgabe, nichts speichern. Sonst käme eine spätere
			// Änderung der Vorgabe bei diesem Nutzer nie an.
			if ($value === $default) {
				$this->config->deleteUserConfig($userId, Application::APP_ID, $key);
			} else {
				$this->set($userId, $key, $value);
			}
		}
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
