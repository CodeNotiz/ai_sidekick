<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Http;

use OCA\MammouthAssistant\Service\AppException;
use OCA\MammouthAssistant\Service\ClientGoneException;
use OCP\AppFramework\Http\ICallbackResponse;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\Response;
use Psr\Log\LoggerInterface;

/** Schickt eine JSON-Zeile nach der anderen, sobald sie da ist. */
class EventStreamResponse extends Response implements ICallbackResponse {
	private int $lastOutput = 0;

	/** @param \Closure(self):void $producer */
	public function __construct(
		private \Closure $producer,
		private LoggerInterface $logger,
		private string $unexpectedError,
	) {
		parent::__construct();
		$this->addHeader('Content-Type', 'application/x-ndjson; charset=utf-8');
		$this->addHeader('Cache-Control', 'no-cache, no-store, no-transform');
		// Nginx soll nicht puffern, sonst käme die Antwort in einem Stück an.
		$this->addHeader('X-Accel-Buffering', 'no');
	}

	public function callback(IOutput $output): void {
		@set_time_limit(0);
		// Selbst merken, wenn der Browser weg ist, damit der Teiltext gespeichert wird.
		ignore_user_abort(true);
		while (ob_get_level() > 0 && @ob_end_clean()) {
		}
		try {
			($this->producer)($this);
		} catch (ClientGoneException) {
			// Der Nutzer hat gestoppt.
		} catch (AppException $e) {
			$this->write(['error' => $e->getMessage()]);
		} catch (\Throwable $e) {
			$this->logger->error('Unerwarteter Fehler im Mammouth-Assistenten', ['exception' => $e, 'app' => 'mammouth_assistant']);
			$this->write(['error' => $this->unexpectedError]);
		}
	}

	public function send(array $event): void {
		$this->write($event);
		if (connection_aborted() === 1) {
			throw new ClientGoneException();
		}
	}

	/** Lebenszeichen, höchstens alle zwei Sekunden. */
	public function ping(): void {
		if (time() - $this->lastOutput >= 2) {
			$this->send(['ping' => true]);
		}
	}

	private function write(array $event): void {
		$this->lastOutput = time();
		echo json_encode($event, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE) . "\n";
		flush();
	}
}
