<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Tools;

use OC\Files\Search\SearchComparison;
use OC\Files\Search\SearchOrder;
use OC\Files\Search\SearchQuery;
use OCA\MammouthAssistant\Service\AdminConfig;
use OCA\MammouthAssistant\Service\AppException;
use OCA\MammouthAssistant\Service\FileService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Search\ISearchComparison;
use OCP\Files\Search\ISearchOrder;
use OCP\IL10N;
use OCP\IURLGenerator;

/** Dateien des Nutzers nach Namen suchen und ihren Text lesen. */
class FileTools implements ToolSource {
	private const MAX_RESULTS = 30;
	private const MAX_CHARS = 30_000;

	public function __construct(
		private IRootFolder $root,
		private FileService $files,
		private AdminConfig $admin,
		private IURLGenerator $url,
		private IL10N $l,
	) {
	}

	public function getId(): string {
		return 'files';
	}

	public function getName(): string {
		return $this->l->t('Files');
	}

	public function isAvailable(string $userId): bool {
		return $this->admin->isOn('files');
	}

	public function getTools(string $userId): array {
		return [
			new Tool(
				'files_search',
				'Searches the files and folders of the user by name, newest first. It does not search the content of files. Without a query it lists the files changed most recently.',
				['type' => 'object', 'properties' => [
					'query' => ['type' => 'string', 'description' => 'Part of the file name, a single keyword works best'],
				], 'required' => []],
			),
			new Tool(
				'files_read',
				'Reads the text of a file found with files_search. Supports text files, PDF and office documents, but not images. Long files are returned in parts.',
				['type' => 'object', 'properties' => [
					'id' => ['type' => 'integer', 'description' => 'id of the file from files_search'],
					'offset' => ['type' => 'integer', 'description' => 'Character to start at, 0 by default. Use next_offset of the previous part to continue'],
				], 'required' => ['id']],
			),
		];
	}

	public function describe(string $tool, array $arguments): string {
		if ($tool === 'files_read') {
			return '';
		}
		return is_string($arguments['query'] ?? null) ? trim($arguments['query']) : '';
	}

	public function call(string $userId, string $tool, array $arguments, \DateTimeZone $zone): array {
		return $tool === 'files_read'
			? $this->read($userId, $arguments)
			: $this->search($userId, mb_substr($this->describe($tool, $arguments), 0, 200), $zone);
	}

	private function search(string $userId, string $query, \DateTimeZone $zone): array {
		$home = $this->root->getUserFolder($userId);
		$nodes = $query === '' ? $home->getRecent(self::MAX_RESULTS + 1) : $home->search(new SearchQuery(
			new SearchComparison(ISearchComparison::COMPARE_LIKE, 'name', '%' . addcslashes($query, '\\%_') . '%'),
			self::MAX_RESULTS + 1, 0,
			[new SearchOrder(ISearchOrder::DIRECTION_DESCENDING, 'mtime')],
		));
		$list = [];
		foreach (array_slice($nodes, 0, self::MAX_RESULTS) as $node) {
			$list[] = [
				'id' => $node->getId(),
				'path' => (string)$home->getRelativePath($node->getPath()),
				'type' => $node instanceof Folder ? 'folder' : $node->getMimeType(),
				'size' => $node instanceof File ? $node->getSize() : null,
				'modified' => (new \DateTimeImmutable('@' . $node->getMTime()))->setTimezone($zone)->format('Y-m-d H:i'),
				'url' => $this->url->linkToRouteAbsolute('files.view.showFile', ['fileid' => $node->getId()]),
			];
		}
		return ['files' => $list]
			+ (count($nodes) > self::MAX_RESULTS ? ['note' => 'There are more results. Use a more specific query.'] : []);
	}

	private function read(string $userId, array $arguments): array {
		$id = $arguments['id'] ?? null;
		if (!is_numeric($id)) {
			throw new AppException('id must be a number from files_search.');
		}
		$offset = is_numeric($arguments['offset'] ?? null) ? max(0, (int)$arguments['offset']) : 0;
		$file = $this->files->readText($userId, (int)$id);
		$length = mb_strlen($file['text']);
		$next = $offset + self::MAX_CHARS;
		return ['name' => $file['name'], 'length' => $length, 'text' => mb_substr($file['text'], $offset, self::MAX_CHARS)]
			+ ($next < $length ? ['next_offset' => $next] : []);
	}
}
