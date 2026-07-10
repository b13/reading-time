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
use B13\ReadingTime\Http\InternalRequestService;
use B13\ReadingTime\Service\ActivationService;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Save trigger: when tt_content on a page changes, kick off a cache-bypassing
 * frontend subrequest so the reading time of that page and language is
 * recalculated through the single source of truth (the FE render listener).
 *
 * Implemented as a DataHandler hook (available in v13 and v14); wrapping it
 * here keeps any future migration to a PSR-14 DataHandler event contained.
 *
 * The manual flag is honoured downstream by the persister — when set, the
 * subrequest recalculates but does not overwrite the minutes.
 */
final class RecalculateOnContentChange
{
    /** @var array<int, true> Pages already scheduled in this DataHandler run. */
    private array $handledPages = [];

    public function __construct(
        private readonly SettingsFactory $settingsFactory,
        private readonly ActivationService $activationService,
        private readonly InternalRequestService $internalRequestService,
        private readonly ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param string $status   "new" or "update"
     * @param string $table    Affected table
     * @param int|string $id    Record uid (may be a NEW... placeholder)
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_afterDatabaseOperations(
        string $status,
        string $table,
        int|string $id,
        array $fieldArray,
        DataHandler $dataHandler,
    ): void {
        if ($table !== 'tt_content') {
            return;
        }

        $uid = $this->resolveUid($id, $dataHandler);
        if ($uid === 0) {
            return;
        }

        $record = $this->fetchContentRecord($uid);
        if ($record === null) {
            return;
        }

        $pageId = (int)$record['pid'];
        $languageId = (int)$record['sys_language_uid'];

        // enableAutoOnSave is resolved per site of the affected page.
        if (!$this->settingsFactory->fromPageId($pageId)->enableAutoOnSave) {
            return;
        }

        if (isset($this->handledPages[$pageId]) || !$this->activationService->isActiveForPageId($pageId)) {
            return;
        }
        $this->handledPages[$pageId] = true;

        $this->internalRequestService->triggerRecalculation($pageId, $languageId);
    }

    private function resolveUid(int|string $id, DataHandler $dataHandler): int
    {
        if (MathUtility::canBeInterpretedAsInteger($id)) {
            return (int)$id;
        }
        // NEW... placeholder — resolve to the real uid assigned during this run.
        $resolved = $dataHandler->substNEWwithIDs[$id] ?? 0;
        return (int)$resolved;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchContentRecord(int $uid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()->removeAll();

        $row = $queryBuilder
            ->select('pid', 'sys_language_uid')
            ->from('tt_content')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAssociative();

        return $row !== false ? $row : null;
    }
}
