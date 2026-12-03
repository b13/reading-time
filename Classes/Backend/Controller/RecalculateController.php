<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Backend\Controller;

use B13\ReadingTime\Configuration\SettingsFactory;
use B13\ReadingTime\Http\InternalRequestService;
use B13\ReadingTime\Service\ActivationService;
use B13\ReadingTime\Service\ResultCache;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Backend AJAX endpoint behind the "recalculate reading time" button.
 *
 * It sends the recalculation request for the page and language (which
 * recalculates and persists the value through the render listener) and returns
 * the stored value and the fresh calculation, so the FormEngine field can
 * update in place without saving the whole form.
 *
 * When the manual flag is set, the fresh value is returned as a suggestion
 * only; the JavaScript asks the editor to confirm before applying it.
 *
 * Access: the editor must be allowed to edit the page properties of that page
 * in that language, the same as for the form the button lives in.
 */
final class RecalculateController
{
    public function __construct(
        private readonly InternalRequestService $internalRequestService,
        private readonly ActivationService $activationService,
        private readonly ResultCache $resultCache,
        private readonly SettingsFactory $settingsFactory,
    ) {
    }

    public function recalculateAction(ServerRequestInterface $request): ResponseInterface
    {
        $body = (array)$request->getParsedBody();
        $pageId = (int)($body['pageId'] ?? 0);
        $languageId = (int)($body['languageId'] ?? 0);

        if ($pageId <= 0 || $languageId < 0) {
            return new JsonResponse(['success' => false, 'message' => 'Missing page id.'], 400);
        }

        $page = $this->activationService->fetchPage($pageId);
        if ($page === null) {
            return new JsonResponse(['success' => false, 'message' => 'Page not found.'], 404);
        }
        // The value is keyed by the default-language page; a translated row
        // passed in by mistake is resolved to its default-language page.
        if ((int)($page['sys_language_uid'] ?? 0) > 0 && (int)($page['l10n_parent'] ?? 0) > 0) {
            $languageId = (int)$page['sys_language_uid'];
            $pageId = (int)$page['l10n_parent'];
            $page = $this->activationService->fetchPage($pageId);
            if ($page === null) {
                return new JsonResponse(['success' => false, 'message' => 'Page not found.'], 404);
            }
        }

        if (!$this->hasAccess($pageId, $languageId)) {
            return new JsonResponse(['success' => false, 'message' => 'Access denied.'], 403);
        }

        if (!$this->activationService->isActive($page, $this->settingsFactory->fromPageId($pageId))) {
            return new JsonResponse(['success' => false, 'message' => 'Reading time is not enabled for this page.'], 422);
        }

        $success = $this->internalRequestService->triggerRecalculation($pageId, $languageId);

        // Re-read the stored value from the row of the requested language (a
        // translation keeps its own value), plus the fresh calculation the
        // render listener cached.
        $localizedPage = $this->activationService->fetchLocalizedPage($pageId, $languageId);
        if ($localizedPage === null) {
            return new JsonResponse(['success' => false, 'message' => 'The page has no translation in this language.'], 404);
        }
        $isManual = (int)($localizedPage['tx_readingtime_manual'] ?? 0) === 1;
        $persistedMinutes = (int)($localizedPage['tx_readingtime_minutes'] ?? 0);
        $suggested = $this->resultCache->fetch($pageId, $languageId);
        $calculatedAt = (int)($localizedPage['tx_readingtime_calculated_at'] ?? 0);

        return new JsonResponse([
            'success' => $success,
            'manual' => $isManual,
            // The value currently stored on the page.
            'minutes' => $persistedMinutes,
            // The fresh calculation. On a non-manual page this equals the stored
            // value; on a manual page it is the suggestion the editor may apply.
            'suggested' => $suggested !== null ? $suggested->minutes : $persistedMinutes,
            'words' => $suggested !== null ? $suggested->words : (int)($localizedPage['tx_readingtime_words'] ?? 0),
            // When the stored value last changed, formatted like the read-only
            // field in the form, so the JavaScript can show it as is.
            'calculatedAt' => $calculatedAt > 0 ? BackendUtility::datetime($calculatedAt) : '',
        ]);
    }

    private function hasAccess(int $pageId, int $languageId): bool
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof BackendUserAuthentication) {
            return false;
        }
        if ($backendUser->isAdmin()) {
            return true;
        }
        // Like FormEngine: the page must be visible within the editor's
        // mounts, and editable itself. The edit clause must not go into
        // readPageAccess(), which applies it to the whole rootline and would
        // reject an editor who may only see the site root.
        $page = BackendUtility::readPageAccess($pageId, $backendUser->getPagePermsClause(Permission::PAGE_SHOW));
        if ($page === false || !$backendUser->doesUserHaveAccess($page, Permission::PAGE_EDIT)) {
            return false;
        }
        return $backendUser->check('tables_modify', 'pages')
            && $backendUser->checkLanguageAccess($languageId)
            && $backendUser->check('non_exclude_fields', 'pages:tx_readingtime_minutes');
    }
}
