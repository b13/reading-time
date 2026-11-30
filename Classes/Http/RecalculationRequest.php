<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Http;

/**
 * Request attribute marking a verified recalculation request for one page and
 * language. Only a request carrying this attribute is calculated and persisted.
 */
final class RecalculationRequest
{
    public const ATTRIBUTE = 'reading_time.recalculation';

    public function __construct(
        public readonly int $pageId,
        public readonly int $languageId,
    ) {
    }

    public function matches(int $pageId, int $languageId): bool
    {
        return $this->pageId === $pageId && $this->languageId === $languageId;
    }
}
