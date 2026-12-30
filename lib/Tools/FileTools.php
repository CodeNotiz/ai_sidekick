<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Tools;

use OCA\AiSidekick\AppInfo\Application;
use OCA\AiSidekick\Service\AdminConfig;
use OCA\AiSidekick\Service\AppException;
use OCA\AiSidekick\Service\FileService;
use OCP\Config\IUserConfig;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IURLGenerator;

/** Dateien des Nutzers nach Namen suchen, ihren Text lesen und neue Dateien anlegen. */
class FileTools implements ActionSource {
	private const MAX_RESULTS = 30;
	private const MAX_CHARS = 30_000;
	private const MAX_NEW = 300_000;

	public function __construct(
		private IRootFolder $root,
		private FileService $files,
		private AdminConfig $admin,
		private IUserConfig $config,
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
			new Tool(
				'files_create',
				'Prepares a new file in Nextcloud, for example to save an answer. Existing files are never overwritten. Always pass the complete content.',
				['type' => 'object', 'properties' => [
					'name' => ['type' => 'string', 'description' => 'File name ending in ' . implode(', ', array_map(static fn (string $e): string => '.' . $e, FileService::WRITABLE)) . '. Use .docx if the user wants a Word document, .xlsx for Excel or a spreadsheet and .md if no format is mentioned'],
					'content' => ['type' => 'string', 'description' => 'Complete text. Use Markdown for .md and .docx, it is converted for .docx. For .xlsx use one Markdown table per sheet with a heading above it as the sheet name. Cells can contain simple formulas in English notation such as =SUM(B2:B5), the header is row 1'],
					'folder' => ['type' => 'string', 'description' => 'Path of the folder, only if the user asks for a certain one. / is the top level'],
				], 'required' => ['name', 'content']],
				false,
			),
		];
	}

	public function prepare(string $userId, string $tool, array $arguments, \DateTimeZone $zone): Proposal {
		$name = is_string($arguments['name'] ?? null) ? trim($arguments['name']) : '';
		$content = is_string($arguments['content'] ?? null) ? $arguments['content'] : '';
		$folder = is_string($arguments['folder'] ?? null) ? trim($arguments['folder']) : '';
		if (trim($content) === '') {
			throw new AppException('content must not be empty.');
		}
		if (mb_strlen($content) > self::MAX_NEW) {
			throw new AppException('content is too long.');
		}
		$path = $this->files->newPath($folder !== '' ? $folder : $this->defaultFolder($userId), $name);
		return new Proposal($this->l->t('Save file'), $path, [
			Proposal::field($this->l->t('File'), $path),
			Proposal::field($this->l->t('Content'), $content),
		], ['path' => $path, 'content' => $content]);
	}

	/** SettingsService kennt den Ordner auch, braucht aber selbst die Werkzeuge. */
	private function defaultFolder(string $userId): string {
		return $this->config->getValueString($userId, Application::APP_ID, 'folder') ?: $this->admin->text('folder');
	}

	public function execute(string $userId, string $tool, array $data): array {
		$file = $this->files->create($userId, $data['path'], $data['content']);
		return ['fileId' => $file['fileId'], 'path' => $file['path']];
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
		$nodes = $query === '' ? $home->getRecent(self::MAX_RESULTS + 1) : $home->search(new NameQuery($query, self::MAX_RESULTS + 1));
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
