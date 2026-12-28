<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Listener;

use OCA\MammouthAssistant\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;

/**
 * Erlaubt Seiten, die eigene Nextcloud in einem Rahmen zu zeigen. Das braucht
 * das Fenster des Assistenten. Fremde Adressen bleiben gesperrt.
 *
 * @implements IEventListener<Event>
 */
class AllowFrameListener implements IEventListener {
	public function __construct(
		private IAppManager $appManager,
		private IUserSession $session,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof AddContentSecurityPolicyEvent
			&& $this->session->isLoggedIn()
			&& $this->appManager->isEnabledForUser(Application::APP_ID)) {
			$policy = new ContentSecurityPolicy();
			$policy->addAllowedFrameDomain('\'self\'');
			$event->addPolicy($policy);
		}
	}
}
