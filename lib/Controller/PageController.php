<?php

/**
 * SPDX-FileCopyrightText: 2016 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Controller;

use OCA\Deck\Db\Acl;
use OCA\Deck\Db\CardMapper;
use OCA\Deck\NoPermissionException;
use OCA\Deck\Service\BoardService;
use OCA\Deck\Service\CardService;
use OCA\Deck\Service\ConfigService;
use OCA\Deck\Service\ExternalBoardService;
use OCA\Deck\Service\PermissionService;
use OCA\Files\Event\LoadSidebar;
use OCA\Text\Event\LoadEditor;
use OCA\Viewer\Event\LoadViewer;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\Collaboration\Resources\LoadAdditionalScriptsEvent as CollaborationResourcesEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IURLGenerator;

class PageController extends Controller {
	public function __construct(
		string $AppName,
		IRequest $request,
		private PermissionService $permissionService,
		private IInitialState $initialState,
		private BoardService $boardService,
		private ExternalBoardService $externalBoardService,
		private ConfigService $configService,
		private IEventDispatcher $eventDispatcher,
		private CardMapper $cardMapper,
		private IURLGenerator $urlGenerator,
		private CardService $cardService,
		private IConfig $config,
	) {
		parent::__construct($AppName, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		$this->initialState->provideInitialState('maxUploadSize', (int)\OCP\Util::uploadLimit());
		$this->initialState->provideInitialState('canCreate', $this->permissionService->canCreate());
		$this->initialState->provideInitialState('config', $this->configService->getAll());

		$this->initialState->provideInitialState('initialBoards', [
			$this->boardService->findAll(),
		]);

		$this->loadCardAssets();

		$response = new TemplateResponse('deck', 'main', [
			'id-app-content' => '#app-content-vue',
			'id-app-navigation' => '#app-navigation-vue',
		]);

		if ($this->config->getSystemValueBool('debug', false)) {
			$csp = new ContentSecurityPolicy();
			$csp->addAllowedConnectDomain('*');
			$csp->addAllowedScriptDomain('*');
			$response->setContentSecurityPolicy($csp);
		}

		return $response;
	}

	private function loadCardAssets(): void {
		$this->eventDispatcher->dispatchTyped(new LoadSidebar());
		$this->eventDispatcher->dispatchTyped(new CollaborationResourcesEvent());
		if (class_exists(LoadEditor::class)) {
			$this->eventDispatcher->dispatchTyped(new LoadEditor());
		}
		if (class_exists(LoadViewer::class)) {
			$this->eventDispatcher->dispatchTyped(new LoadViewer());
		}
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function indexList(): TemplateResponse {
		return $this->index();
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function indexBoard(int $boardId): TemplateResponse {
		return $this->index();
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function indexBoardDetails(int $boardId): TemplateResponse {
		return $this->index();
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function indexCard(int $cardId): TemplateResponse {
		return $this->index();
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function indexUpcoming(): TemplateResponse {
		return $this->index();
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function embedCard(int $cardId): TemplateResponse {
		$boardId = null;
		try {
			$this->permissionService->checkPermission($this->cardMapper, $cardId, Acl::PERMISSION_READ);
			$card = $this->cardMapper->find($cardId, false);
			if ((int)$card->getDeletedAt() === 0 && !$card->getArchived()) {
				$boardId = $this->cardMapper->findBoardId($cardId);
			}
		} catch (NoPermissionException|DoesNotExistException) {
			// Missing cards and inaccessible cards expose the same response.
		}

		return $this->renderCardEmbed(
			['cardId' => $cardId, 'boardId' => $boardId],
			$boardId !== null ? Http::STATUS_OK : Http::STATUS_NOT_FOUND,
		);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function embedCreateCard(?string $startDate = null, ?string $dueDate = null, ?string $allDay = null): TemplateResponse {
		return $this->renderCardEmbed([
			'cardId' => null,
			'boardId' => null,
			'startdate' => $startDate,
			'duedate' => $dueDate,
			'allDay' => $allDay === '1',
		]);
	}

	private function renderCardEmbed(array $state, int $status = Http::STATUS_OK): TemplateResponse {
		$this->initialState->provideInitialState('cardEmbed', $state);
		$this->initialState->provideInitialState('maxUploadSize', (int)\OCP\Util::uploadLimit());
		$this->initialState->provideInitialState('canCreate', $this->permissionService->canCreate());
		$this->initialState->provideInitialState('config', $this->configService->getAll());
		$this->loadCardAssets();

		$response = new TemplateResponse(
			'deck',
			'main',
			['cardEmbed' => true],
			TemplateResponse::RENDER_AS_USER,
			$status,
		);
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedFrameAncestorDomain("'self'");
		$response->setContentSecurityPolicy($csp);
		return $response;
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function redirectToCard($cardId): RedirectResponse {
		try {
			$this->permissionService->checkPermission($this->cardMapper, $cardId, Acl::PERMISSION_READ);
			return new RedirectResponse($this->cardService->getCardUrl($cardId));
		} catch (\Exception $e) {
			return new RedirectResponse($this->urlGenerator->linkToRouteAbsolute('deck.page.index'));
		}
	}
}
