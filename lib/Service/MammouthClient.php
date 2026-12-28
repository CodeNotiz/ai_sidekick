<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Service;

use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use OCA\MammouthAssistant\AppInfo\Application;
use OCP\AppFramework\Http;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

class MammouthClient {
	private const BASE_URL = 'https://api.mammouth.ai/v1';
	private const MAX_RESPONSE = 80 * 1024 * 1024;

	public function __construct(
		private IClientService $clients,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private IL10N $l,
	) {
	}

	/** @return list<string> */
	public function models(string $key): array {
		$data = $this->json('GET', $this->baseUrl() . '/models', $key);
		$ids = [];
		foreach ($data['data'] ?? [] as $item) {
			if (is_string($item['id'] ?? null)) {
				$ids[] = $item['id'];
			}
		}
		$ids = array_values(array_unique($ids));
		sort($ids, SORT_NATURAL);
		return $ids;
	}

	/**
	 * Öffentliche Liste ohne Schlüssel. Sie nennt bei einem Teil der Modelle die Art.
	 *
	 * @return array<string, string> Modell => Art, leer ohne Angabe
	 */
	public function modelModes(): array {
		$data = $this->json('GET', preg_replace('#/v1$#', '', $this->baseUrl()) . '/public/models', null, timeout: 15);
		$modes = [];
		foreach (is_array($data['data'] ?? null) ? $data['data'] : [] as $item) {
			if (is_string($item['id'] ?? null)) {
				$mode = $item['model_info']['mode'] ?? null;
				$modes[$item['id']] = is_string($mode) ? $mode : '';
			}
		}
		ksort($modes, SORT_NATURAL);
		return $modes;
	}

	public function usage(string $key): array {
		$data = $this->json('GET', preg_replace('#/v1$#', '', $this->baseUrl()) . '/key/info', $key);
		$info = is_array($data['info'] ?? null) ? $data['info'] : $data;
		$number = static fn ($v): ?float => is_numeric($v) ? (float)$v : null;
		return [
			'spend' => $number($info['spend'] ?? null),
			'budget' => $number($info['max_budget'] ?? null),
			'reset' => is_string($info['budget_reset_at'] ?? null) ? $info['budget_reset_at'] : null,
		];
	}

	/**
	 * Chat-Antwort Stück für Stück.
	 *
	 * @param callable(string):void $onText neuer Text
	 * @param callable():void $onWait rund jede Sekunde, solange nichts ankommt
	 * @param array $extra weitere Angaben für die Anfrage, zum Beispiel Werkzeuge
	 * @return array{model:string, finish:?string, cost:?float, toolCalls:list<array>, reasoning:string}
	 */
	public function chat(string $key, string $model, array $messages, int $maxTokens, callable $onText, callable $onWait, array $extra = []): array {
		$parser = new SseParser();
		$raw = '';
		$result = ['model' => $model, 'finish' => null, 'cost' => null];
		$gotEvent = false;
		$calls = [];
		$places = []; // Nummer im Datenstrom => Platz in $calls
		$reasoning = '';

		$handle = function (array $event) use (&$result, &$gotEvent, &$calls, &$places, &$reasoning, $onText): void {
			$gotEvent = true;
			if (isset($event['error'])) {
				throw $this->apiError((int)($event['error']['code'] ?? 500), $event);
			}
			$choice = $event['choices'][0] ?? [];
			$text = self::text($choice['delta']['content'] ?? $choice['message']['content'] ?? null);
			if ($text !== '') {
				$onText($text);
			}
			$part = $choice['delta'] ?? $choice['message'] ?? [];
			$reasoning .= is_string($part['reasoning_content'] ?? null) ? $part['reasoning_content'] : '';
			foreach (is_array($part['tool_calls'] ?? null) ? $part['tool_calls'] : [] as $i => $call) {
				self::mergeToolCall($calls, $places, (int)($call['index'] ?? $i), $call);
			}
			$result['finish'] = $choice['finish_reason'] ?? $result['finish'];
			$result['model'] = is_string($event['model'] ?? null) && $event['model'] !== '' ? $event['model'] : $result['model'];
			if (is_numeric($event['usage']['cost'] ?? null)) {
				$result['cost'] = (float)$event['usage']['cost'];
			}
		};

		$status = $this->send('POST', $this->baseUrl() . '/chat/completions', $key, [
			'model' => $model,
			'messages' => $messages,
			'max_tokens' => $maxTokens,
			'stream' => true,
			'stream_options' => ['include_usage' => true],
		] + $extra, static function (string $bytes, int $status) use ($parser, &$raw, $handle): void {
			if (strlen($raw) < 200_000) {
				$raw .= $bytes;
			}
			if ($status < 400) {
				array_map($handle, $parser->feed($bytes));
			}
		}, $onWait);

		$body = json_decode($raw, true);
		if ($status >= 400) {
			throw $this->apiError($status, is_array($body) ? $body : []);
		}
		array_map($handle, $parser->finish());
		if (!$gotEvent && is_array($body)) {
			// Einzelne Modelle antworten trotz stream=true in einem Stück.
			$handle($body);
		}
		return $result + ['toolCalls' => $calls, 'reasoning' => $reasoning];
	}

	/** Werkzeugaufrufe kommen in Bruchstücken, die Angaben müssen aneinandergehängt werden. */
	private static function mergeToolCall(array &$calls, array &$places, int $index, array $part): void {
		$id = is_string($part['id'] ?? null) ? $part['id'] : '';
		$place = $places[$index] ?? null;
		// Manche Anbieter geben mehreren Aufrufen dieselbe Nummer.
		if ($place === null || ($id !== '' && $calls[$place]['id'] !== '' && $calls[$place]['id'] !== $id)) {
			$place = $places[$index] = count($calls);
			$calls[] = ['id' => '', 'type' => 'function', 'function' => ['name' => '', 'arguments' => '']];
		}
		$function = $part['function'] ?? [];
		$arguments = $function['arguments'] ?? '';
		$calls[$place]['id'] = $id ?: $calls[$place]['id'];
		$calls[$place]['function']['name'] = ($function['name'] ?? '') ?: $calls[$place]['function']['name'];
		$calls[$place]['function']['arguments'] .= is_string($arguments) ? $arguments : json_encode($arguments);
		// Google verlangt seine Signaturen beim nächsten Aufruf unverändert zurück.
		foreach (['provider_specific_fields', 'extra_content'] as $field) {
			if (is_array($part[$field] ?? null)) {
				$calls[$place][$field] = array_replace_recursive($calls[$place][$field] ?? [], $part[$field]);
			}
			if (is_array($function[$field] ?? null)) {
				$calls[$place]['function'][$field] = array_replace_recursive($calls[$place]['function'][$field] ?? [], $function[$field]);
			}
		}
	}

	/**
	 * @param callable():void $onWait
	 * @return array{images:list<string>, text:string, cost:?float} Bilder als Rohdaten
	 */
	public function image(string $key, string $model, string $prompt, callable $onWait): array {
		$data = $this->json('POST', $this->baseUrl() . '/chat/completions', $key, [
			'model' => $model,
			'messages' => [['role' => 'user', 'content' => $prompt]],
			'modalities' => ['image', 'text'],
		], $onWait);

		$message = $data['choices'][0]['message'] ?? [];
		$text = self::text($message['content'] ?? null);
		$urls = [];
		foreach ($message['images'] ?? [] as $image) {
			$url = $image['image_url']['url'] ?? null;
			if (is_string($url)) {
				$urls[] = $url;
			}
		}
		if ($urls === [] && preg_match_all('#data:image/[a-z+]+;base64,[A-Za-z0-9+/=]+#', $text, $found)) {
			$urls = $found[0];
			$text = '';
		}

		$images = [];
		foreach ($urls as $url) {
			if (str_starts_with($url, 'data:')) {
				$bytes = base64_decode(substr($url, (int)strpos($url, ',') + 1), true);
			} elseif (str_starts_with($url, 'https://')) {
				// Ohne API-Schlüssel, die Adresse kann bei einem Drittanbieter liegen.
				$bytes = '';
				$status = $this->send('GET', $url, null, null, static function (string $b) use (&$bytes): void {
					$bytes .= $b;
				}, $onWait);
				$bytes = $status < 400 ? $bytes : false;
			} else {
				$bytes = false;
			}
			if (is_string($bytes) && $bytes !== '') {
				$images[] = $bytes;
			}
		}
		$cost = $data['usage']['cost'] ?? null;
		return ['images' => $images, 'text' => trim($text), 'cost' => is_numeric($cost) ? (float)$cost : null];
	}

	private function baseUrl(): string {
		// Nur per occ änderbar, gedacht für Tests:
		// occ config:app:set mammouth_assistant base_url --value https://…/v1
		return rtrim($this->appConfig->getValueString(Application::APP_ID, 'base_url', self::BASE_URL), '/');
	}

	private function json(string $method, string $url, ?string $key, ?array $payload = null, ?callable $onWait = null, int $timeout = 900): array {
		$raw = '';
		$status = $this->send($method, $url, $key, $payload, static function (string $bytes) use (&$raw): void {
			$raw .= $bytes;
		}, $onWait, $timeout);
		$data = json_decode($raw, true);
		if ($status >= 400 || (is_array($data) && isset($data['error']))) {
			throw $this->apiError($status >= 400 ? $status : 500, is_array($data) ? $data : []);
		}
		if (!is_array($data)) {
			throw new AppException($this->l->t('Mammouth is currently unavailable.'), Http::STATUS_BAD_GATEWAY);
		}
		return $data;
	}

	/**
	 * Schickt die Anfrage und reicht die Antwort sofort weiter. Die Wartefunktion hält
	 * die Verbindung zum Browser am Leben, sonst bricht ein Reverse Proxy bei langsamen
	 * Modellen nach 60 bis 90 Sekunden ab.
	 */
	private function send(string $method, string $url, ?string $key, ?array $payload, callable $onBytes, ?callable $onWait = null, int $timeout = 900): int {
		$status = 0;
		$received = 0;
		// Ausnahmen aus den Rückrufen merken: cURL meldet sonst nur „Schreibfehler“.
		$inner = null;
		$guard = static function (callable $fn) use (&$inner): bool {
			try {
				$fn();
				return true;
			} catch (\Throwable $e) {
				$inner ??= $e;
				return false;
			}
		};

		$options = [
			'headers' => ['Accept' => 'application/json, text/event-stream'],
			'http_errors' => false,
			'connect_timeout' => 15,
			'timeout' => $timeout,
			'on_headers' => static function ($response) use (&$status): void {
				$status = $response->getStatusCode();
			},
			'sink' => FnStream::decorate(Utils::streamFor(''), [
				'write' => static function ($bytes) use (&$received, &$status, $onBytes, $guard): int {
					$received += strlen($bytes);
					if ($received > self::MAX_RESPONSE) {
						return 0;
					}
					return $guard(static fn () => $onBytes($bytes, $status)) ? strlen($bytes) : 0;
				},
			]),
		];
		if ($key !== null) {
			$options['headers']['Authorization'] = 'Bearer ' . $key;
		}
		if ($payload !== null) {
			$options['json'] = $payload;
		}
		if ($onWait !== null) {
			// Direkt über cURL, weil Guzzles „progress“ den Rückgabewert verwirft. Nur er kann
			// eine Anfrage abbrechen, solange Mammouth noch nichts geschickt hat.
			$options['curl'] = [
				\CURLOPT_NOPROGRESS => false,
				\CURLOPT_PROGRESSFUNCTION => static fn (): int => $guard($onWait) ? 0 : 1,
			];
		}

		try {
			$this->clients->newClient()->request($method, $url, $options);
		} catch (\Throwable $e) {
			if ($inner !== null) {
				throw $inner;
			}
			$this->logger->debug('Mammouth nicht erreichbar: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			throw new AppException($this->l->t('Mammouth is currently unavailable.'), Http::STATUS_BAD_GATEWAY);
		}
		if ($inner !== null) {
			throw $inner;
		}
		return $status;
	}

	private function apiError(int $status, array $body): AppException {
		$error = $body['error'] ?? $body['detail'] ?? null;
		$detail = is_array($error) ? ($error['message'] ?? '') : $error;
		$detail = is_string($detail) ? trim(mb_substr($detail, 0, 300)) : '';
		$message = match ($status) {
			400 => $this->l->t('Mammouth rejected the request. The model may not support it.'),
			401 => $this->l->t('The API key is invalid.'),
			402 => $this->l->t('Your Mammouth credit is used up.'),
			403, 404 => $this->l->t('This model is not available.'),
			413 => $this->l->t('The request is too large.'),
			429 => $this->l->t('The Mammouth limit has been reached. Please try again later.'),
			default => $this->l->t('Mammouth is currently unavailable.'),
		};
		// Bei 401 steht im Detail oft ein Teil des Schlüssels, deshalb dort weglassen.
		if ($detail !== '' && $status !== 401) {
			$message .= ' (' . $detail . ')';
		}
		$this->logger->debug('Mammouth-Fehler ' . $status, ['app' => Application::APP_ID]);
		if (in_array($status, [400, 404, 422], true)) {
			return new RejectedException($message, Http::STATUS_BAD_GATEWAY);
		}
		return new AppException($message, $status === 401 ? Http::STATUS_PRECONDITION_FAILED : Http::STATUS_BAD_GATEWAY);
	}

	private static function text(mixed $content): string {
		if (is_array($content)) {
			$content = implode('', array_map(
				static fn ($part) => is_array($part) && is_string($part['text'] ?? null) ? $part['text'] : '',
				$content,
			));
		}
		return is_string($content) ? $content : '';
	}
}
