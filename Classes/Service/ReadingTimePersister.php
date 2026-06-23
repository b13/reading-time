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

use B13\ReadingTime\Dto\ReadingTimeResult;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Writes the calculated reading time into the page record.
 *
 * Persistence rules (the hardest invariant of the extension):
 *   - When the manual switch (tx_readingtime_manual) is set, the automatic
 *     path NEVER writes the minutes. It may still refresh the transparency
 *     fields (words, calculated_at) so editors see what the automatic value
 *     would have been.
 *   - Otherwise the minutes are only written when they actually changed,
 *     avoiding needless writes on every cache rebuild.
 *
 * Writes go through a direct DB connection (not the DataHandler) so the
 * frontend write path cannot re-trigger the save listener — no recursion.
 */
final class ReadingTimePersister
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly ActivationService $activationService,
    ) {
    }

    /**
     * Persists the result for the given page/language. Respects the manual
     * flag. Returns true when the minutes field was written.
     */
    public function persist(int $pageId, ReadingTimeResult $result, int $timestamp): bool
    {
        $page = $this->activationService->fetchPage($pageId);
        if ($page === null) {
            return false;
        }

        $isManual = (int)($page['tx_readingtime_manual'] ?? 0) === 1;
        $currentMinutes = (int)($page['tx_readingtime_minutes'] ?? 0);

        $fields = [
            'tx_readingtime_words' => $result->words,
            'tx_readingtime_calculated_at' => $timestamp,
        ];

        $minutesWritten = false;
        if (!$isManual && $result->minutes !== $currentMinutes) {
            $fields['tx_readingtime_minutes'] = $result->minutes;
            $minutesWritten = true;
        }

        $this->connectionPool
            ->getConnectionForTable('pages')
            ->update('pages', $fields, ['uid' => $pageId]);

        return $minutesWritten;
    }

    /**
     * Forces the minutes value onto a page regardless of the manual flag.
     * Used only by the backend "recalculate" button after the editor has
     * confirmed overwriting a manual value.
     */
    public function forceMinutes(int $pageId, ReadingTimeResult $result, int $timestamp): void
    {
        $this->connectionPool
            ->getConnectionForTable('pages')
            ->update('pages', [
                'tx_readingtime_minutes' => $result->minutes,
                'tx_readingtime_words' => $result->words,
                'tx_readingtime_calculated_at' => $timestamp,
            ], ['uid' => $pageId]);
    }

    public static function create(): self
    {
        return GeneralUtility::makeInstance(self::class);
    }
}
