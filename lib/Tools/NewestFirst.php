<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Tools;

use OCP\Files\FileInfo;
use OCP\Files\Search\ISearchOrder;

class NewestFirst implements ISearchOrder {
	public function getDirection(): string {
		return self::DIRECTION_DESCENDING;
	}

	public function getField(): string {
		return 'mtime';
	}

	public function getExtra(): string {
		return '';
	}

	public function sortFileInfo(FileInfo $a, FileInfo $b): int {
		return $b->getMTime() <=> $a->getMTime();
	}
}
