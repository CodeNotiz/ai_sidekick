<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Command;

use OCA\AiSidekick\AppInfo\Application;
use OCP\App\IAppManager;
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
		private IAppManager $appManager,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('ai_sidekick:delete-data')
			->setDescription('Permanently deletes all chats, API keys, templates and settings of all users. Saved files are kept.')
			->addOption('old-app', null, InputOption::VALUE_NONE, 'Only delete what the former app mammouth_assistant has left behind')
			->addOption('force', 'f', InputOption::VALUE_NONE, 'Do not ask for confirmation');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$old = $input->getOption('old-app');
		if ($old && $this->appManager->isEnabledForAnyone(ImportOldApp::OLD_APP)) {
			$output->writeln('<error>Please disable the app mammouth_assistant first.</error>');
			return self::FAILURE;
		}
		if ($old && $this->db->tableExists('mammouth_chats') && !$this->appConfig->getValueBool(Application::APP_ID, ImportOldApp::DONE)) {
			$output->writeln('<comment>The data of the old app has not been imported yet. You can do this with ai_sidekick:import-old-app.</comment>');
		}
		$output->writeln(($old ? 'Only the data of the former app mammouth_assistant is affected. ' : '')
			. 'This permanently deletes all chats, API keys, templates and settings of all users. Files saved in Nextcloud are kept.');
		if (!$input->getOption('force')
			&& !$this->getHelper('question')->ask($input, $output, new ConfirmationQuestion('Delete everything? [y/N] ', false))) {
			$output->writeln('Nothing was deleted.');
			return self::FAILURE;
		}
		if ($old) {
			$this->deleteOldApp();
		} else {
			foreach (['ai_sidekick_actions', 'ai_sidekick_messages', 'ai_sidekick_chats'] as $table) {
				$this->db->getQueryBuilder()->delete($table)->executeStatement();
			}
			$this->deleteConfig(Application::APP_ID, self::KEEP);
		}
		$output->writeln('All data has been deleted.');
		return self::SUCCESS;
	}

	private function deleteOldApp(): void {
		foreach (['mammouth_messages', 'mammouth_chats'] as $table) {
			if ($this->db->tableExists($table)) {
				$this->db->dropTable($table);
			}
		}
		// Sonst würde Nextcloud die Tabellen bei einer erneuten Installation nicht mehr anlegen.
		$qb = $this->db->getQueryBuilder();
		$qb->delete('migrations')
			->where($qb->expr()->eq('app', $qb->createNamedParameter(ImportOldApp::OLD_APP)))
			->executeStatement();
		$this->deleteConfig(ImportOldApp::OLD_APP, []);
	}

	private function deleteConfig(string $app, array $keep): void {
		$this->userConfig->deleteApp($app);
		foreach (array_diff($this->appConfig->getKeys($app), $keep) as $key) {
			$this->appConfig->deleteKey($app, $key);
		}
	}
}
