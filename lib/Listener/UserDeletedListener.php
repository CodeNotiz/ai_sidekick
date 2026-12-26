<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Listener;

use OCA\MammouthAssistant\Db\ChatRepository;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/** @implements IEventListener<Event> */
class UserDeletedListener implements IEventListener {
	public function __construct(
		private ChatRepository $chats,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$this->chats->deleteAllForUser($event->getUser()->getUID());
		}
	}
}
