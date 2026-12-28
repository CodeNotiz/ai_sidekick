<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Command;

use OCA\MammouthAssistant\AppInfo\Application;
use OCP\Config\IUserConfig;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

/**
 * Löscht alle Daten der App, bevor sie entfernt wird.
 *
 * Bewusst kein Deinstallationsschritt: Nextcloud führt den schon beim Deaktivieren
 * aus, dann wären nach einem Klick alle Chats weg.
 */
class DeleteData extends Command {
	/** Diese Einträge verwaltet Nextcloud selbst. */
	private const KEEP = ['enabled', 'installed_version', 'types'];

	public function __construct(
		private IDBConnection $db,
		private IUserConfig $userConfig,
		private IAppConfig $appConfig,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('mammouth_assistant:delete-data')
			->setDescription('Permanently deletes all chats, API keys, templates and settings of all users. Saved files are kept.')
			->addOption('force', 'f', InputOption::VALUE_NONE, 'Do not ask for confirmation');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$output->writeln('This permanently deletes all chats, API keys, templates and settings of all users. Files saved in Nextcloud are kept.');
		if (!$input->getOption('force')
			&& !$this->getHelper('question')->ask($input, $output, new ConfirmationQuestion('Delete everything? [y/N] ', false))) {
			$output->writeln('Nothing was deleted.');
			return self::FAILURE;
		}
		foreach (['mammouth_messages', 'mammouth_chats'] as $table) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($table)->executeStatement();
		}
		$this->userConfig->deleteApp(Application::APP_ID);
		foreach ($this->appConfig->getKeys(Application::APP_ID) as $key) {
			if (!in_array($key, self::KEEP, true)) {
				$this->appConfig->deleteKey(Application::APP_ID, $key);
			}
		}
		$output->writeln('All data has been deleted.');
		return self::SUCCESS;
	}
}
