<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Service;

use B13\ReadingTime\Configuration\ReadingTimeSettings;
use B13\ReadingTime\Dto\ReadingTimeResult;

/**
 * Turns normalized plain text into a reading time in whole minutes.
 *
 * Pure and side-effect free: the same input and settings always yield the same
 * result, which makes it trivial to unit test. All knobs (words per minute,
 * minimum minutes, image surcharge) are passed in as resolved per-site
 * settings.
 */
final class ReadingTimeCalculator
{
    /**
     * @param string $text Normalized plain text (no markup).
     * @param int $imageCount Number of images in the main content.
     */
    public function calculate(string $text, ReadingTimeSettings $settings, int $imageCount = 0): ReadingTimeResult
    {
        $words = $this->countWords($text);

        if ($words === 0 && $imageCount === 0) {
            return new ReadingTimeResult(0, 0);
        }

        $seconds = ($words / $settings->wordsPerMinute) * 60;
        $seconds += $imageCount * $settings->imageSeconds;

        $minutes = (int)ceil($seconds / 60);
        $minutes = max($minutes, $settings->minMinutes);

        return new ReadingTimeResult($minutes, $words);
    }

    /**
     * Counts words in a Unicode/multibyte-safe way by splitting on any
     * whitespace run.
     */
    public function countWords(string $text): int
    {
        $text = trim($text);
        if ($text === '') {
            return 0;
        }

        $parts = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        return $parts === false ? 0 : count($parts);
    }
}
