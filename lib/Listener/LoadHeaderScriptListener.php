<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Listener;

use OCA\MammouthAssistant\AppInfo\Application;
use OCA\MammouthAssistant\Service\AdminConfig;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/**
 * Setzt auf jeder Seite das Symbol des Assistenten in die Kopfleiste.
 *
 * @implements IEventListener<Event>
 */
class LoadHeaderScriptListener implements IEventListener {
	public function __construct(
		private IAppManager $appManager,
		private AdminConfig $admin,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof BeforeTemplateRenderedEvent
			&& $event->isLoggedIn()
			&& $event->getResponse()->getRenderAs() === TemplateResponse::RENDER_AS_USER
			&& $this->appManager->isEnabledForUser(Application::APP_ID)
			&& $this->admin->isOn('header')) {
			Util::addScript(Application::APP_ID, Application::APP_ID . '-header');
		}
	}
}
