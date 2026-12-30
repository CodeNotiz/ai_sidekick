<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Service;

use OCA\AiSidekick\AppInfo\Application;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IL10N;

/** Einstellungen der Administration, sie gelten für alle Nutzer. */
class AdminConfig {
	public const MAX_INSTRUCTIONS = 8000;

	private const MAX_TEMPLATES = 50;

	/** Name in der Oberfläche => [Schlüssel in der Datenbank, Vorgabe] */
	private const SWITCHES = [
		'header' => ['feature_header', true],
		'chat' => ['feature_chat', true],
		'files' => ['feature_files', true],
		'text' => ['feature_text', true],
		'images' => ['feature_images', true],
		'calendar' => ['feature_calendar', true],
		'tools' => ['feature_tools', true],
		'actions' => ['feature_actions', true],
		'userInstructions' => ['user_instructions', true],
		// Kostet eine zusätzliche Anfrage vom Guthaben des Nutzers, deshalb anfangs aus.
		'autoTitle' => ['auto_title', false],
	];

	private const TEXTS = [
		'chatModel' => ['chat_model', 'mammouth-recommended'],
		'imageModel' => ['image_model', 'gpt-image-2'],
		'folder' => ['folder', 'Mammouth'],
		'instructions' => ['instructions', ''],
		'titleInstructions' => ['title_instructions', 'Write a short title of at most six words for this conversation. Use the language of the conversation. Output only the title in plain text, without quotation marks.'],
	];

	private const NUMBERS = [
		'maxTokens' => ['max_tokens', 8192, 256, 128000],
		'historyMessages' => ['history_messages', 0, 0, 1000],
	];

	/** Art => Schlüssel in der Datenbank. Eine leere Liste erlaubt alle Modelle. */
	private const LISTS = [
		'allowedChat' => 'allowed_chat_models',
		'allowedImage' => 'allowed_image_models',
	];

	public function __construct(
		private IAppConfig $config,
		private IL10N $l,
	) {
	}

	public function isOn(string $name): bool {
		[$key, $default] = self::SWITCHES[$name];
		return $this->config->getValueBool(Application::APP_ID, $key, $default);
	}

	public function text(string $name): string {
		[$key, $default] = self::TEXTS[$name];
		return $this->config->getValueString(Application::APP_ID, $key, '') ?: $default;
	}

	public function number(string $name): int {
		[$key, $default] = self::NUMBERS[$name];
		return $this->config->getValueInt(Application::APP_ID, $key, $default);
	}

	/** Die Vorgabe ist immer erlaubt, sonst stünden Nutzer ohne nutzbares Modell da. */
	public function isModelAllowed(string $type, string $model): bool {
		$allowed = $this->list($type === 'image' ? 'allowedImage' : 'allowedChat');
		return $allowed === [] || in_array($model, $allowed, true) || $model === $this->text($type === 'image' ? 'imageModel' : 'chatModel');
	}

	/** @return list<array{title:string, text:string}> Vorlagen für alle Nutzer */
	public function templates(): array {
		return $this->config->getValueArray(Application::APP_ID, 'templates', [], lazy: true);
	}

	/** Prüft eine Vorlagenliste, auch die der Nutzer. */
	public function cleanTemplates(array $templates): array {
		if (count($templates) > self::MAX_TEMPLATES) {
			throw $this->invalid();
		}
		return array_map(function (mixed $template): array {
			$title = is_array($template) ? $template['title'] ?? null : null;
			$text = is_array($template) ? $template['text'] ?? null : null;
			if (!is_string($title) || !is_string($text) || trim($title) === '' || trim($text) === '' || mb_strlen(trim($title)) > 100) {
				throw $this->invalid();
			}
			return ['title' => trim($title), 'text' => $this->instructionText($text)];
		}, array_values($templates));
	}

	/** @return list<string> */
	private function list(string $name): array {
		return $this->config->getValueArray(Application::APP_ID, self::LISTS[$name], []);
	}

	/** Abgeschaltete Funktionen auch auf dem Server sperren, nicht nur in der Oberfläche. */
	public function requireFeature(string $name): void {
		if (!$this->isOn($name)) {
			throw new AppException($this->l->t('This feature has been disabled by the administration.'), Http::STATUS_FORBIDDEN);
		}
	}

	/** Was die App im Browser wissen muss. Die Anweisungen der Administration gehören nicht dazu. */
	public function features(): array {
		return array_map($this->isOn(...), ['chat' => 'chat', 'files' => 'files', 'text' => 'text', 'images' => 'images', 'calendar' => 'calendar', 'tools' => 'tools', 'actions' => 'actions', 'userInstructions' => 'userInstructions']);
	}

	public function export(): array {
		$values = [];
		foreach (array_keys(self::SWITCHES) as $name) {
			$values[$name] = $this->isOn($name);
		}
		foreach (array_keys(self::TEXTS) as $name) {
			$values[$name] = $this->text($name);
		}
		foreach (array_keys(self::NUMBERS) as $name) {
			$values[$name] = $this->number($name);
		}
		foreach (array_keys(self::LISTS) as $name) {
			$values[$name] = $this->list($name);
		}
		$values['templates'] = $this->templates();
		return $values;
	}

	/** Erst alles prüfen, dann speichern. Unbekannte Namen werden ignoriert. */
	public function update(array $values): void {
		$clean = [];
		foreach ($values as $name => $value) {
			if (isset(self::SWITCHES[$name])) {
				if (!is_bool($value)) {
					throw $this->invalid();
				}
				$clean[$name] = $value;
			} elseif ($name === 'templates') {
				if (!is_array($value)) {
					throw $this->invalid();
				}
				$clean[$name] = $this->cleanTemplates($value);
			} elseif (isset(self::NUMBERS[$name])) {
				[, , $min, $max] = self::NUMBERS[$name];
				if (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]) === false) {
					throw $this->invalid();
				}
				$clean[$name] = (int)$value;
			} elseif (isset(self::LISTS[$name])) {
				if (!is_array($value) || count($value) > 1000 || array_filter($value, is_string(...)) !== $value) {
					throw $this->invalid();
				}
				$clean[$name] = array_values(array_unique(array_map($this->modelId(...), $value)));
			} elseif (isset(self::TEXTS[$name])) {
				if (!is_string($value)) {
					throw $this->invalid();
				}
				$clean[$name] = match ($name) {
					'chatModel', 'imageModel' => $this->modelId($value),
					'folder' => $this->folder($value),
					default => $this->instructionText($value),
				};
			}
		}
		foreach ($clean as $name => $value) {
			match (true) {
				$name === 'templates' => $this->config->setValueArray(Application::APP_ID, 'templates', $value, lazy: true),
				is_bool($value) => $this->config->setValueBool(Application::APP_ID, self::SWITCHES[$name][0], $value),
				is_int($value) => $this->config->setValueInt(Application::APP_ID, self::NUMBERS[$name][0], $value),
				is_array($value) => $this->config->setValueArray(Application::APP_ID, self::LISTS[$name], $value),
				default => $this->config->setValueString(Application::APP_ID, self::TEXTS[$name][0], $value),
			};
		}
	}

	public function modelId(string $model): string {
		$model = trim($model);
		if (preg_match('#^[\w.:/+-]{1,128}$#', $model) !== 1) {
			throw $this->invalid();
		}
		return $model;
	}

	public function maxTokens(int $max): int {
		[, , $min, $limit] = self::NUMBERS['maxTokens'];
		if ($max < $min || $max > $limit) {
			throw $this->invalid();
		}
		return $max;
	}

	public function folder(string $folder): string {
		$folder = trim($folder, "/ \t\n");
		if ($folder === '' || strlen($folder) > 200 || in_array('..', explode('/', $folder), true)) {
			throw $this->invalid();
		}
		return $folder;
	}

	public function instructionText(string $text): string {
		$text = trim($text);
		if (mb_strlen($text) > self::MAX_INSTRUCTIONS) {
			throw new AppException($this->l->t('The text is too long.'));
		}
		return $text;
	}

	private function invalid(): AppException {
		return new AppException($this->l->t('Invalid input.'));
	}
}
