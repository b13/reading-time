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

use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration as CoreExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Typed wrapper around TYPO3's ExtensionConfiguration for the reading_time
 * extension. Centralizes defaults so a fresh install works without
 * LocalConfiguration entries.
 */
final class ExtensionConfiguration
{
    public const MODE_TYPOSCRIPT = 'typoscript';
    public const MODE_SELECTOR = 'selector';
    public const MODE_FIELDS = 'fields';

    public const DEFAULT_WORDS_PER_MINUTE = 200;
    public const DEFAULT_MIN_MINUTES = 1;
    public const DEFAULT_IMAGE_SECONDS = 0;
    public const DEFAULT_EXTRACTION_MODE = self::MODE_TYPOSCRIPT;
    public const DEFAULT_CSS_SELECTOR = 'main';
    public const DEFAULT_COLPOS_LIST = '0';
    public const DEFAULT_ENABLE_AUTO_ON_SAVE = true;
    public const DEFAULT_REQUIRE_PER_PAGE_OPT_IN = false;

    public function __construct(
        private readonly CoreExtensionConfiguration $coreConfig,
    ) {
    }

    public function getWordsPerMinute(): int
    {
        $value = (int)$this->get('wordsPerMinute', self::DEFAULT_WORDS_PER_MINUTE);
        return $value > 0 ? $value : self::DEFAULT_WORDS_PER_MINUTE;
    }

    public function getMinMinutes(): int
    {
        $value = (int)$this->get('minMinutes', self::DEFAULT_MIN_MINUTES);
        return $value >= 0 ? $value : self::DEFAULT_MIN_MINUTES;
    }

    public function getImageSeconds(): int
    {
        $value = (int)$this->get('imageSeconds', self::DEFAULT_IMAGE_SECONDS);
        return $value >= 0 ? $value : self::DEFAULT_IMAGE_SECONDS;
    }

    public function getExtractionMode(): string
    {
        $value = (string)$this->get('extractionMode', self::DEFAULT_EXTRACTION_MODE);
        return in_array($value, [self::MODE_TYPOSCRIPT, self::MODE_SELECTOR, self::MODE_FIELDS], true)
            ? $value
            : self::DEFAULT_EXTRACTION_MODE;
    }

    public function getCssSelector(): string
    {
        $value = trim((string)$this->get('cssSelector', self::DEFAULT_CSS_SELECTOR));
        return $value !== '' ? $value : self::DEFAULT_CSS_SELECTOR;
    }

    /** @return list<int> */
    public function getColPosList(): array
    {
        $raw = (string)$this->get('colPosList', self::DEFAULT_COLPOS_LIST);
        $list = GeneralUtility::intExplode(',', $raw, true);
        return $list !== [] ? $list : [0];
    }

    public function isAutoOnSaveEnabled(): bool
    {
        return (bool)$this->get('enableAutoOnSave', self::DEFAULT_ENABLE_AUTO_ON_SAVE);
    }

    /** @return list<int> */
    public function getEnabledDoktypes(): array
    {
        $raw = (string)$this->get('enabledDoktypes', '');
        return GeneralUtility::intExplode(',', $raw, true);
    }

    public function requiresPerPageOptIn(): bool
    {
        return (bool)$this->get('requirePerPageOptIn', self::DEFAULT_REQUIRE_PER_PAGE_OPT_IN);
    }

    private function get(string $path, mixed $default): mixed
    {
        try {
            $value = $this->coreConfig->get('reading_time', $path);
            return $value !== null && $value !== '' ? $value : $default;
        } catch (ExtensionConfigurationExtensionNotConfiguredException | ExtensionConfigurationPathDoesNotExistException) {
            return $default;
        }
    }
}
