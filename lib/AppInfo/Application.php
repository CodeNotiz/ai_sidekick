<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\AppInfo;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\AiSidekick\Listener\AllowFrameListener;
use OCA\AiSidekick\Listener\LoadFilesScriptListener;
use OCA\AiSidekick\Listener\LoadHeaderScriptListener;
use OCA\AiSidekick\Listener\UserDeletedListener;
use OCA\AiSidekick\Search\ChatSearchProvider;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'ai_sidekick';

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
