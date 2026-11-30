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
     * Persists the result for the given page and language. Respects the manual
     * flag. Returns true when the minutes field was written.
     *
     * The value is written to the row of the requested language: for language 0
     * that is the page itself, for a translation the localized row. Each
     * language therefore keeps its own reading time and manual flag.
     */
    public function persist(int $pageId, int $languageId, ReadingTimeResult $result, int $timestamp): bool
    {
        $page = $this->activationService->fetchLocalizedPage($pageId, $languageId);
        if ($page === null) {
            return false;
        }

        $targetUid = (int)$page['uid'];
        $isManual = (int)($page['tx_readingtime_manual'] ?? 0) === 1;
        $currentMinutes = (int)($page['tx_readingtime_minutes'] ?? 0);
        $currentWords = (int)($page['tx_readingtime_words'] ?? 0);

        $minutesChanged = !$isManual && $result->minutes !== $currentMinutes;
        $wordsChanged = $result->words !== $currentWords;

        // Nothing changed — skip the write entirely. This keeps a page render
        // on a cache miss (the only time this runs, see the listener) free of
        // database writes when the content has not actually changed, so even a
        // full cache flush on a high-traffic site does not cause write load.
        if (!$minutesChanged && !$wordsChanged) {
            return false;
        }

        $connection = $this->connectionPool->getConnectionForTable('pages');
        $fields = [
            'tx_readingtime_words' => $result->words,
            'tx_readingtime_calculated_at' => $timestamp,
        ];

        if ($minutesChanged) {
            // The manual flag is part of the condition, so an editor switching
            // to manual between the read above and this write always wins.
            $affected = $connection->update(
                'pages',
                $fields + ['tx_readingtime_minutes' => $result->minutes],
                ['uid' => $targetUid, 'tx_readingtime_manual' => 0]
            );
            if ($affected > 0) {
                return true;
            }
            if (!$wordsChanged) {
                return false;
            }
        }

        $connection->update('pages', $fields, ['uid' => $targetUid]);
        return false;
    }
}
