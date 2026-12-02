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

/**
 * Immutable, resolved reading-time configuration for one context (usually one
 * site). Produced by {@see SettingsFactory} from the site set settings with the
 * global extension configuration as the installation-wide fallback, so the same
 * value object is used no matter where the values ultimately came from.
 *
 * @phpstan-type ColPosList list<int>
 */
final class ReadingTimeSettings
{
    public const MODE_TYPOSCRIPT = 'typoscript';
    public const MODE_SELECTOR = 'selector';
    public const MODE_FIELDS = 'fields';

    /**
     * @param list<int> $colPosList  Main-content columns for modes A and C.
     */
    public function __construct(
        public readonly int $wordsPerMinute,
        public readonly int $minMinutes,
        public readonly int $imageSeconds,
        public readonly string $extractionMode,
        public readonly string $cssSelector,
        public readonly array $colPosList,
        public readonly bool $enableAutoOnSave,
        public readonly bool $requirePerPageOptIn,
    ) {
    }

    /**
     * @param list<int> $colPosList
     */
    public function withColPosList(array $colPosList): self
    {
        return new self(
            wordsPerMinute: $this->wordsPerMinute,
            minMinutes: $this->minMinutes,
            imageSeconds: $this->imageSeconds,
            extractionMode: $this->extractionMode,
            cssSelector: $this->cssSelector,
            colPosList: $colPosList,
            enableAutoOnSave: $this->enableAutoOnSave,
            requirePerPageOptIn: $this->requirePerPageOptIn,
        );
    }
}
