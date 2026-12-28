<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Controller;

use OCA\MammouthAssistant\AppInfo\Application;
use OCA\MammouthAssistant\Service\SettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Util;

class PageController extends Controller {
	private string $userId;

	public function __construct(
		IRequest $request,
		private IInitialState $initialState,
		private SettingsService $settings,
		private IL10N $l,
		?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
		// Ohne Anmeldung ist die Kennung null. Nextcloud weist die Anfrage erst danach ab.
		$this->userId = $userId ?? '';
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(bool $window = false): TemplateResponse {
		if ($window) {
			Util::addStyle(Application::APP_ID, 'window');
		}
		$this->initialState->provideInitialState('settings', $this->settings->export($this->userId));
		Util::addScript(Application::APP_ID, Application::APP_ID . '-main');
		return new TemplateResponse(Application::APP_ID, 'main', ['pageTitle' => $this->l->t('Assistant (Mammouth.ai API)')]);
	}
}
