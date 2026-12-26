<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Listener;

use OCA\MammouthAssistant\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/**
 * Setzt auf jeder Seite das Mammouth-Symbol in die Kopfleiste.
 *
 * @implements IEventListener<Event>
 */
class LoadHeaderScriptListener implements IEventListener {
	public function __construct(
		private IAppManager $appManager,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof BeforeTemplateRenderedEvent
			&& $event->isLoggedIn()
			&& $event->getResponse()->getRenderAs() === TemplateResponse::RENDER_AS_USER
			&& $this->appManager->isEnabledForUser(Application::APP_ID)) {
			Util::addScript(Application::APP_ID, Application::APP_ID . '-header');
		}
	}
}
