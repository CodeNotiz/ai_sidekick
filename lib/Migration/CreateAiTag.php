<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Migration;

use OCA\MammouthAssistant\Service\AiTagService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Legt das Schlagwort „Generated using AI“ vorab an. Dürfen nur Administratoren
 * Schlagwörter erstellen, könnte ein normaler Nutzer das beim ersten Bild nicht.
 */
class CreateAiTag implements IRepairStep {
	public function __construct(
		private AiTagService $aiTag,
	) {
	}

	public function getName(): string {
		return 'Prepare the tag for AI generated images';
	}

	public function run(IOutput $output): void {
		try {
			$this->aiTag->getOrCreate();
		} catch (\Throwable $e) {
			$output->warning('Tag could not be created: ' . $e->getMessage());
		}
	}
}
