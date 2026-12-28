<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Search;

use OCA\MammouthAssistant\AppInfo\Application;
use OCA\MammouthAssistant\Db\ChatRepository;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;

/** Chats in der Nextcloud-Suche. Jeder findet nur seine eigenen. */
class ChatSearchProvider implements IProvider {
	public function __construct(
		private ChatRepository $chats,
		private IURLGenerator $url,
		private IL10N $l,
	) {
	}

	public function getId(): string {
		return Application::APP_ID;
	}

	public function getName(): string {
		return $this->l->t('Assistant (Mammouth.ai API)');
	}

	public function getOrder(string $route, array $routeParameters): ?int {
		return str_starts_with($route, Application::APP_ID . '.') ? -1 : 60;
	}

	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$offset = max(0, (int)$query->getCursor());
		$limit = max(1, $query->getLimit());
		$found = $this->chats->search($user->getUID(), $query->getTerm(), $limit, $offset);
		$app = $this->url->linkToRouteAbsolute(Application::APP_ID . '.page.index');
		$icon = $this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg'));
		$entries = array_map(static fn (array $chat): SearchResultEntry => new SearchResultEntry(
			'', $chat['title'], $chat['snippet'],
			$app . '#/chat/' . $chat['id'] . ($chat['messageId'] ? '/' . $chat['messageId'] : ''),
			$icon,
		), $found);
		return count($found) < $limit
			? SearchResult::complete($this->getName(), $entries)
			: SearchResult::paginated($this->getName(), $entries, $offset + $limit);
	}
}
