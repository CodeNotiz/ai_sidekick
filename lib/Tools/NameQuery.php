<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Tools;

use OCP\Files\Search\ISearchComparison;
use OCP\Files\Search\ISearchOperator;
use OCP\Files\Search\ISearchOrder;
use OCP\Files\Search\ISearchQuery;
use OCP\IUser;

/**
 * Dateisuche nach einem Teil des Namens, neueste zuerst.
 *
 * Folder::search() mit einem einfachen Text kennt keine Obergrenze, und fertige
 * Klassen dafür gibt es nur im internen Teil von Nextcloud.
 */
class NameQuery implements ISearchQuery {
	public function __construct(
		private string $name,
		private int $limit,
	) {
	}

	public function getSearchOperation(): ISearchOperator {
		return new class('%' . addcslashes($this->name, '\\%_') . '%') implements ISearchComparison {
			private array $hints = [];

			public function __construct(
				private string $pattern,
			) {
			}

			public function getType(): string {
				return self::COMPARE_LIKE;
			}

			public function getField(): string {
				return 'name';
			}

			public function getExtra(): string {
				return '';
			}

			public function getValue(): string {
				return $this->pattern;
			}

			public function getQueryHint(string $name, $default) {
				return $this->hints[$name] ?? $default;
			}

			public function setQueryHint(string $name, $value): void {
				$this->hints[$name] = $value;
			}
		};
	}

	public function getLimit(): int {
		return $this->limit;
	}

	public function getOffset(): int {
		return 0;
	}

	public function getOrder(): array {
		return [new NewestFirst()];
	}

	public function getUser(): ?IUser {
		return null;
	}

	public function limitToHome(): bool {
		return false;
	}

	public function getSelectFields(): array {
		return [];
	}
}
