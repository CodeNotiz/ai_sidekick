<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Controller;

use OCA\MammouthAssistant\AppInfo\Application;
use OCA\MammouthAssistant\Service\AdminConfig;
use OCA\MammouthAssistant\Service\AppException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/** Ohne NoAdminRequired: Nextcloud lässt hier nur Administratoren durch. */
class AdminController extends Controller {
	public function __construct(
		IRequest $request,
		private AdminConfig $admin,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[FrontpageRoute(verb: 'PUT', url: '/api/admin')]
	public function save(array $values): DataResponse {
		try {
			$this->admin->update($values);
			return new DataResponse($this->admin->export());
		} catch (AppException $e) {
			return new DataResponse(['error' => $e->getMessage()], $e->getCode());
		}
	}
}
