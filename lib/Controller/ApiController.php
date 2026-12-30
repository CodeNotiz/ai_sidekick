<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Controller;

use OCA\AiSidekick\AppInfo\Application;
use OCA\AiSidekick\Db\ChatRepository;
use OCA\AiSidekick\Http\EventStreamResponse;
use OCA\AiSidekick\Service\AppException;
use OCA\AiSidekick\Service\AssistantService;
use OCA\AiSidekick\Service\CalendarService;
use OCA\AiSidekick\Service\FileService;
use OCA\AiSidekick\Service\MammouthClient;
use OCA\AiSidekick\Service\ModelService;
use OCA\AiSidekick\Service\SettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

class ApiController extends Controller {
	private string $userId;

	public function __construct(
		IRequest $request,
		private AssistantService $assistant,
		private ChatRepository $chats,
		private FileService $files,
		private MammouthClient $client,
		private SettingsService $settings,
		private ModelService $models,
		private CalendarService $calendars,
		private LoggerInterface $logger,
		private IL10N $l,
		?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
		// Ohne Anmeldung ist die Kennung null. Nextcloud weist die Anfrage erst danach ab.
		$this->userId = $userId ?? '';
	}

	// Einstellungen

	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	#[FrontpageRoute(verb: 'PUT', url: '/api/key')]
	public function setKey(string $key): DataResponse {
		return $this->respond(function () use ($key): array {
			$key = trim($key);
			if ($key !== '') {
				if (preg_match('/^[\x21-\x7E]{8,500}$/', $key) !== 1) {
					throw new AppException($this->l->t('The API key is invalid.'));
				}
				$this->client->models($key); // wirft bei ungültigem Schlüssel
			}
			$this->settings->setKey($this->userId, $key);
			$this->models->forget($this->userId);
			return $this->settings->export($this->userId);
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/settings')]
	public function saveSettings(array $values): DataResponse {
		return $this->respond(function () use ($values): array {
			$this->settings->update($this->userId, $values);
			return $this->settings->export($this->userId);
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/models')]
	public function models(): DataResponse {
		return $this->respond(function (): array {
			return $this->models->forUser($this->userId, $this->settings->getKey($this->userId));
		});
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/usage')]
	public function usage(): DataResponse {
		return $this->respond(fn (): array => $this->client->usage($this->settings->getKey($this->userId)));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/templates')]
	public function templates(): DataResponse {
		return $this->respond(fn (): array => $this->settings->templates($this->userId));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/templates')]
	public function saveTemplates(array $templates): DataResponse {
		return $this->respond(function () use ($templates): array {
			$this->settings->setTemplates($this->userId, $templates);
			return $this->settings->templates($this->userId);
		});
	}

	// Chats

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/chats')]
	public function listChats(): DataResponse {
		return $this->respond(fn (): array => $this->chats->listForUser($this->userId));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/search')]
	public function searchChats(string $query = ''): DataResponse {
		return $this->respond(fn (): array => $this->chats->search($this->userId, $query));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/chats/{id}')]
	public function getChat(int $id): DataResponse {
		return $this->respond(function () use ($id): array {
			$chat = $this->chats->get($id, $this->userId);
			// Ein inzwischen gesperrtes Modell durch die Vorgabe ersetzen, damit der Chat weitergehen kann.
			$chat['model'] = $this->settings->allowedOr('chat', (string)($chat['model'] ?? ''), $this->settings->chatModel($this->userId));
			$chat['messages'] = array_map(static function (array $m): array {
				unset($m['fileText']);
				return $m;
			}, $this->chats->messages($id));
			return $chat;
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/chats/{id}')]
	public function renameChat(int $id, string $title): DataResponse {
		return $this->respond(function () use ($id, $title): array {
			$this->chats->get($id, $this->userId);
			if (trim($title) === '') {
				throw new AppException($this->l->t('Invalid input.'));
			}
			$this->chats->rename($id, trim($title));
			return $this->chats->get($id, $this->userId);
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/chats/{id}')]
	public function deleteChat(int $id): DataResponse {
		return $this->respond(function () use ($id): array {
			$this->chats->get($id, $this->userId);
			$this->chats->delete($id);
			return [];
		});
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/api/chats/{id}/messages')]
	public function sendMessage(int $id, string $content = '', array $fileIds = [], string $model = '', array $sources = [], string $timeZone = ''): EventStreamResponse {
		return $this->stream(fn (EventStreamResponse $out) => $this->assistant->send($out, $this->userId, $id, $content, $fileIds, $this->model($model), $sources, $timeZone));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/api/chats/{id}/retry')]
	public function retry(int $id, string $model = '', array $sources = [], string $timeZone = ''): EventStreamResponse {
		return $this->stream(fn (EventStreamResponse $out) => $this->assistant->retry($out, $this->userId, $id, $this->model($model), $sources, $timeZone));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/api/actions/{id}')]
	public function decideAction(int $id, bool $confirm): DataResponse {
		return $this->respond(function () use ($id, $confirm): array {
			try {
				return $this->assistant->decide($this->userId, $id, $confirm);
			} catch (AppException $e) {
				throw $e;
			} catch (\Throwable $e) {
				$this->logger->error('Bestätigte Änderung ist fehlgeschlagen', ['exception' => $e, 'app' => Application::APP_ID]);
				throw new AppException($this->l->t('Unexpected error.'), Http::STATUS_INTERNAL_SERVER_ERROR);
			}
		});
	}

	// Texte und Bilder

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/api/text')]
	public function text(string $action, string $text, string $option = '', string $model = ''): EventStreamResponse {
		return $this->stream(fn (EventStreamResponse $out) => $this->assistant->text($out, $this->userId, $action, $option, $text, $this->model($model)));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/api/images')]
	public function createImage(string $prompt, string $model): EventStreamResponse {
		return $this->stream(fn (EventStreamResponse $out) => $this->assistant->image($out, $this->userId, $prompt, $this->settings->requireModel('image', $model)));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/images')]
	public function listImages(): DataResponse {
		return $this->respond(fn (): array => $this->files->listImages($this->userId, $this->settings->imageFolder($this->userId)));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/api/save')]
	public function save(string $name, string $content, string $format = 'md'): DataResponse {
		return $this->respond(fn (): array => $this->files->saveText($this->userId, $this->settings->folder($this->userId), $name, $content, $format));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/calendars')]
	public function listCalendars(): DataResponse {
		return $this->respond(fn (): array => $this->calendars->writable($this->userId));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/api/events/find')]
	public function findEvents(int $chatId, int $messageId, string $model = '', string $timeZone = ''): EventStreamResponse {
		return $this->stream(fn (EventStreamResponse $out) => $this->assistant->events($out, $this->userId, $chatId, $messageId, $this->model($model), $timeZone));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/api/events')]
	public function addEvents(string $calendar, array $events, string $timeZone = ''): DataResponse {
		return $this->respond(function () use ($calendar, $events, $timeZone): array {
			$this->settings->requireFeature('calendar');
			return ['results' => $this->calendars->add($this->userId, $calendar, $events, $timeZone)];
		});
	}

	private function model(string $model): string {
		return $model === '' ? $this->settings->chatModel($this->userId) : $this->settings->requireModel('chat', $model);
	}

	private function respond(callable $fn): DataResponse {
		try {
			return new DataResponse($fn());
		} catch (AppException $e) {
			return new DataResponse(['error' => $e->getMessage()], $e->getCode());
		}
	}

	private function stream(\Closure $fn): EventStreamResponse {
		return new EventStreamResponse($fn, $this->logger, $this->l->t('Unexpected error.'));
	}
}
