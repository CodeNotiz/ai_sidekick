<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\AppInfo;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\MammouthAssistant\Listener\AllowFrameListener;
use OCA\MammouthAssistant\Listener\LoadFilesScriptListener;
use OCA\MammouthAssistant\Listener\LoadHeaderScriptListener;
use OCA\MammouthAssistant\Listener\UserDeletedListener;
use OCA\MammouthAssistant\Search\ChatSearchProvider;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'mammouth_assistant';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerEventListener(LoadAdditionalScriptsEvent::class, LoadFilesScriptListener::class);
		$context->registerEventListener(BeforeTemplateRenderedEvent::class, LoadHeaderScriptListener::class);
		$context->registerEventListener(AddContentSecurityPolicyEvent::class, AllowFrameListener::class);
		$context->registerSearchProvider(ChatSearchProvider::class);
		$context->registerEventListener(UserDeletedEvent::class, UserDeletedListener::class);
	}

	public function boot(IBootContext $context): void {
	}
}
