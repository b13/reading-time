<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\EventListener;

use B13\ReadingTime\Configuration\SettingsFactory;
use B13\ReadingTime\Http\RecalculationRequest;
use B13\ReadingTime\Service\ActivationService;
use B13\ReadingTime\Service\ContentExtractor;
use B13\ReadingTime\Service\ReadingTimeCalculator;
use B13\ReadingTime\Service\ReadingTimePersister;
use B13\ReadingTime\Service\ResultCache;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * Source of truth for the reading-time value.
 *
 * Calculates only for a verified recalculation request (see
 * RecalculationRequestAuthenticator), never for a regular visitor: a visitor's
 * render may be a workspace preview, a plugin detail view, a variant for a
 * frontend user group, or another page type, none of which describes the page
 * as a whole. The recalculation request is rendered without a page cache, as an
 * anonymous visitor, in the live workspace.
 *
 * It extracts the main content, calculates the minutes, caches the result as a
 * suggestion for the backend, and persists it unless the page is manual. When
 * the minutes changed, the page cache of the page is flushed so the frontend
 * shows the new value right away.
 */
final class CalculateReadingTimeOnPageRender
{
    /** Cache tag flushed when a reading time changes; add it to lists that show reading times of other pages. */
    public const CACHE_TAG = 'tx_readingtime';

    public function __construct(
        private readonly SettingsFactory $settingsFactory,
        private readonly ActivationService $activationService,
        private readonly ContentExtractor $contentExtractor,
        private readonly ReadingTimeCalculator $calculator,
        private readonly ReadingTimePersister $persister,
        private readonly ResultCache $resultCache,
        private readonly CacheManager $cacheManager,
        private readonly Context $context,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $request = $event->getRequest();
        $recalculation = $request->getAttribute(RecalculationRequest::ATTRIBUTE);
        if (!$recalculation instanceof RecalculationRequest) {
            return;
        }

        $pageId = $this->resolvePageId($request);
        $languageId = (int)$this->context->getPropertyFromAspect('language', 'id', 0);
        if ($pageId === 0 || !$recalculation->matches($pageId, $languageId) || !$this->isDefaultPageType($request)) {
            return;
        }

        // The visitor never sees this request, but a failure here must not turn
        // into a broken page or a failed save either.
        try {
            $this->calculate($request, $this->getRenderedContent($event), $pageId, $languageId);
        } catch (\Throwable $e) {
            $this->logger->error('Reading-time calculation failed for page {page}, language {language}: {message}', [
                'page' => $pageId,
                'language' => $languageId,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    private function calculate(ServerRequestInterface $request, string $renderedHtml, int $pageId, int $languageId): void
    {
        $settings = $this->settingsFactory->fromRequest($request);

        $page = $this->activationService->fetchPage($pageId);
        if ($page === null || !$this->activationService->isActive($page, $settings)) {
            return;
        }

        $html = $this->contentExtractor->extract($request, $renderedHtml, $pageId, $languageId, $settings);
        if ($html === null) {
            // The main content could not be determined at all: keep the stored
            // value rather than replacing it with 0.
            return;
        }

        $imageCount = $settings->imageSeconds > 0 ? $this->contentExtractor->countImages($html) : 0;
        $result = $this->calculator->calculate($this->contentExtractor->normalize($html), $settings, $imageCount);

        // Cached even on a manual page, where the persister does not write the
        // minutes: the backend Recalculate button offers it as a suggestion.
        $this->resultCache->store($pageId, $languageId, $result);

        if ($this->persister->persist($pageId, $languageId, $result, $this->now())) {
            $this->cacheManager->flushCachesInGroupByTags('pages', ['pageId_' . $pageId, self::CACHE_TAG]);
        }
    }

    private function resolvePageId(ServerRequestInterface $request): int
    {
        // The page-information request attribute exists in both v13.4 and v14.
        $pageInformation = $request->getAttribute('frontend.page.information');
        return $pageInformation instanceof PageInformation ? $pageInformation->getId() : 0;
    }

    private function isDefaultPageType(ServerRequestInterface $request): bool
    {
        $routing = $request->getAttribute('routing');
        return !$routing instanceof PageArguments || (int)$routing->getPageType() === 0;
    }

    /**
     * Reads the rendered page content across versions: v14 exposes it on the
     * event, v13 keeps it on the frontend controller.
     */
    private function getRenderedContent(AfterCacheableContentIsGeneratedEvent $event): string
    {
        if (method_exists($event, 'getContent')) {
            return $event->getContent();
        }
        // TYPO3 v13: the content lives on the frontend controller, which v14
        // removed from the event. The guard is intentionally version-dependent.
        if (method_exists($event, 'getController')) {
            $content = $event->getController()->content ?? '';
            return is_string($content) ? $content : '';
        }
        return '';
    }

    private function now(): int
    {
        return (int)$this->context->getPropertyFromAspect('date', 'timestamp', time());
    }
}
