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
use B13\ReadingTime\Service\ActivationService;
use B13\ReadingTime\Service\ContentExtractor;
use B13\ReadingTime\Service\ReadingTimeCalculator;
use B13\ReadingTime\Service\ReadingTimePersister;
use B13\ReadingTime\Service\ResultCache;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * Source of truth for the reading-time value.
 *
 * Fires on AfterCacheableContentIsGeneratedEvent (TYPO3 v13 and v14), which
 * only runs while the page cache is being built — i.e. on a cache miss or the
 * cache-bypassing internal subrequest. On a plain cache hit it does not run,
 * so a cached, unchanged page is never written to (acceptance criterion 10).
 *
 * It extracts the main content, calculates the minutes, and persists them
 * only when the manual flag is off and the value actually changed.
 */
final class CalculateReadingTimeOnPageRender
{
    public function __construct(
        private readonly SettingsFactory $settingsFactory,
        private readonly ActivationService $activationService,
        private readonly ContentExtractor $contentExtractor,
        private readonly ReadingTimeCalculator $calculator,
        private readonly ReadingTimePersister $persister,
        private readonly ResultCache $resultCache,
        private readonly Context $context,
    ) {
    }

    public function __invoke(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $request = $event->getRequest();
        $pageId = $this->resolvePageId($request);
        if ($pageId === 0) {
            return;
        }

        $settings = $this->settingsFactory->fromRequest($request);

        $page = $this->activationService->fetchPage($pageId);
        if ($page === null || !$this->activationService->isActive($page, $settings)) {
            return;
        }

        $languageId = (int)$this->context->getPropertyFromAspect('language', 'id', 0);
        $renderedHtml = $this->getRenderedContent($event);

        $text = $this->contentExtractor->extract(
            $request,
            $renderedHtml,
            $pageId,
            $languageId,
            $settings,
        );

        $imageCount = $settings->imageSeconds > 0
            ? $this->contentExtractor->countImages($renderedHtml)
            : 0;

        $result = $this->calculator->calculate($text, $settings, $imageCount);

        // Always cache the computed result so the backend "recalculate" button
        // can surface it as a suggestion — even on a manual page, where the
        // persister will not write the minutes.
        $this->resultCache->store($pageId, $languageId, $result);

        $this->persister->persist($pageId, $languageId, $result, $this->now());
    }

    private function resolvePageId(ServerRequestInterface $request): int
    {
        // The page-information request attribute exists in both v13.4 and v14
        // and replaces the removed TypoScriptFrontendController access.
        $pageInformation = $request->getAttribute('frontend.page.information');
        return $pageInformation instanceof PageInformation ? $pageInformation->getId() : 0;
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
