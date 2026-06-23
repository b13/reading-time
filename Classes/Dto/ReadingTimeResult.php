<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Dto;

/**
 * Immutable result of a reading-time calculation.
 */
final class ReadingTimeResult
{
    public function __construct(
        public readonly int $minutes,
        public readonly int $words,
    ) {
    }
}
