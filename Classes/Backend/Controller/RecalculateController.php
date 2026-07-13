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
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * Backend AJAX endpoint behind the "recalculate reading time" button.
 *
 * It fires the internal frontend subrequest (which recalculates and persists
 * the value through the render listener) and returns the freshly stored value
 * for the page and language so the FormEngine field can update in place,
 * without saving the whole form.
 *
 * When the manual flag is set, the value is recalculated and returned as a
 * suggestion only; the frontend asks the editor to confirm before applying it.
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
        $body = $request->getParsedBody();
        $pageId = (int)($body['pageId'] ?? $request->getQueryParams()['pageId'] ?? 0);
        $languageId = (int)($body['languageId'] ?? $request->getQueryParams()['languageId'] ?? 0);

        if ($pageId === 0) {
            return new JsonResponse(['success' => false, 'message' => 'Missing page id.'], 400);
        }

        $page = $this->activationService->fetchPage($pageId);
        if ($page === null || !$this->activationService->isActive($page, $this->settingsFactory->fromPageId($pageId))) {
            return new JsonResponse(['success' => false, 'message' => 'Reading time is not enabled for this page.'], 422);
        }

        $success = $this->internalRequestService->triggerRecalculation($pageId, $languageId);

        // Re-read the freshly persisted value from the row of the requested
        // language (a translation keeps its own value), plus the freshly
        // computed suggestion the render listener cached.
        $page = $this->activationService->fetchLocalizedPage($pageId, $languageId) ?? $page;
        $isManual = (int)($page['tx_readingtime_manual'] ?? 0) === 1;
        $persistedMinutes = (int)($page['tx_readingtime_minutes'] ?? 0);
        $suggested = $this->resultCache->fetch($pageId, $languageId);

        return new JsonResponse([
            'success' => $success,
            'manual' => $isManual,
            // The value currently stored on the page.
            'minutes' => $persistedMinutes,
            // The freshly calculated value. On a non-manual page this equals
            // the persisted value; on a manual page it is the suggestion the
            // editor may confirm to apply.
            'suggested' => $suggested !== null ? $suggested->minutes : $persistedMinutes,
            'words' => $suggested !== null ? $suggested->words : (int)($page['tx_readingtime_words'] ?? 0),
        ]);
    }
}
