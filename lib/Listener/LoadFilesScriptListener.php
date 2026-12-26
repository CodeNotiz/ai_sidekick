<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Listener;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\MammouthAssistant\AppInfo\Application;
use OCA\MammouthAssistant\Service\AdminConfig;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/** @implements IEventListener<Event> */
class LoadFilesScriptListener implements IEventListener {
	public function __construct(
		private IAppManager $appManager,
		private AdminConfig $admin,
	) {
	}

	public function handle(Event $event): void {
		// Bei einer auf Gruppen beschränkten App soll niemand sonst den Menüeintrag sehen.
		if ($event instanceof LoadAdditionalScriptsEvent
			&& $this->appManager->isEnabledForUser(Application::APP_ID)
			&& $this->admin->isOn('chat')
			&& $this->admin->isOn('files')) {
			Util::addInitScript(Application::APP_ID, Application::APP_ID . '-files');
		}
	}
}
