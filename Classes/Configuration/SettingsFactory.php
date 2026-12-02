<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Configuration;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * Resolves the effective {@see ReadingTimeSettings} for a given context.
 *
 * Precedence per value: the site set settings (`readingTime.*`, editable per
 * site in the site configuration) win; the global extension configuration
 * (ext_conf_template) serves as the installation-wide fallback default, so a
 * site that does not ship the set still behaves sensibly.
 *
 * One value can also be set per page: the main-content columns from the Page
 * TSconfig value `tx_readingtime.colPosList` win over the site setting, so they
 * can differ by page type or backend layout — see {@see PageColPosList}. It
 * applies whenever the page is known (fromPageId(), and fromRequest() for a
 * frontend request).
 *
 * These are the calculation knobs only. Which doktypes reading time applies to
 * (field visibility and calculation) is decided by the Page TSconfig list
 * `tx_readingtime.doktypes` — see {@see PageDoktypeActivation}.
 */
final class SettingsFactory
{
    public function __construct(
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly SiteFinder $siteFinder,
        private readonly PageColPosList $pageColPosList,
    ) {
    }

    public function fromRequest(ServerRequestInterface $request): ReadingTimeSettings
    {
        $site = $request->getAttribute('site');
        $settings = $site instanceof Site ? $this->fromSite($site) : $this->fromGlobals();
        $pageInformation = $request->getAttribute('frontend.page.information');
        return $pageInformation instanceof PageInformation
            ? $this->applyPage($settings, $pageInformation->getId())
            : $settings;
    }

    public function fromPageId(int $pageId): ReadingTimeSettings
    {
        try {
            $settings = $this->fromSite($this->siteFinder->getSiteByPageId($pageId));
        } catch (\Throwable) {
            $settings = $this->fromGlobals();
        }
        return $this->applyPage($settings, $pageId);
    }

    private function applyPage(ReadingTimeSettings $settings, int $pageId): ReadingTimeSettings
    {
        $colPosList = $this->pageColPosList->get($pageId);
        return $colPosList !== null ? $settings->withColPosList($colPosList) : $settings;
    }

    public function fromSite(Site $site): ReadingTimeSettings
    {
        return $this->build($site->getSettings());
    }

    /**
     * Installation-wide fallback built purely from the extension configuration.
     * Used when no site context is available (CLI, tests) or a site ships no
     * reading-time settings.
     */
    public function fromGlobals(): ReadingTimeSettings
    {
        return $this->build(null);
    }

    private function build(?SiteSettings $settings): ReadingTimeSettings
    {
        $config = $this->extensionConfiguration;

        $rawColPos = trim((string)$this->get($settings, 'colPosList', implode(',', $config->getColPosList())));
        $colPosList = GeneralUtility::intExplode(',', $rawColPos, true) ?: [0];

        $mode = (string)$this->get($settings, 'extractionMode', $config->getExtractionMode());
        if (!in_array($mode, [ReadingTimeSettings::MODE_TYPOSCRIPT, ReadingTimeSettings::MODE_SELECTOR, ReadingTimeSettings::MODE_FIELDS], true)) {
            $mode = $config->getExtractionMode();
        }

        $wordsPerMinute = (int)$this->get($settings, 'wordsPerMinute', $config->getWordsPerMinute());
        $minMinutes = (int)$this->get($settings, 'minMinutes', $config->getMinMinutes());
        $imageSeconds = (int)$this->get($settings, 'imageSeconds', $config->getImageSeconds());
        $cssSelector = trim((string)$this->get($settings, 'cssSelector', $config->getCssSelector()));

        return new ReadingTimeSettings(
            wordsPerMinute: $wordsPerMinute > 0 ? $wordsPerMinute : $config->getWordsPerMinute(),
            minMinutes: max(0, $minMinutes),
            imageSeconds: max(0, $imageSeconds),
            extractionMode: $mode,
            cssSelector: $cssSelector !== '' ? $cssSelector : $config->getCssSelector(),
            colPosList: $colPosList,
            enableAutoOnSave: (bool)$this->get($settings, 'enableAutoOnSave', $config->isAutoOnSaveEnabled()),
            requirePerPageOptIn: (bool)$this->get($settings, 'requirePerPageOptIn', $config->requiresPerPageOptIn()),
        );
    }

    private function get(?SiteSettings $settings, string $key, mixed $default): mixed
    {
        return $settings?->get('readingTime.' . $key, $default) ?? $default;
    }
}
