<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Hooks;

use B13\ReadingTime\Configuration\SettingsFactory;
use B13\ReadingTime\Http\InternalRequestService;
use B13\ReadingTime\Service\ActivationService;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Recalculates the reading time of a page when its content changes.
 *
 * While a DataHandler run creates, updates, moves, copies, deletes or restores
 * content elements, the affected page and language pairs are collected. When
 * the run is finished, one recalculation request per pair is sent.
 *
 * Changing the backend layout of a page also recalculates it, in every
 * language it exists in: Page TSconfig may count other columns per layout.
 * Changes that affect a whole subtree (the layout for subpages, Page TSconfig)
 * are left to the reading-time:recalculate command.
 *
 * Changes inside a workspace and imports are skipped: the value always
 * describes the live content, and an import would otherwise fire one request
 * per page. Publishing a workspace version of a content element changes the
 * live content, so it does recalculate.
 */
final class DataHandlerHook
{
    private const COMMANDS = ['move', 'copy', 'delete', 'undelete', 'localize', 'copyToLanguage'];

    /**
     * Pending page/language pairs, kept per DataHandler instance so nested or
     * consecutive runs in one process do not share state.
     *
     * @var array<int, array<string, array{0: int, 1: int}>>
     */
    private array $pending = [];

    public function __construct(
        private readonly SettingsFactory $settingsFactory,
        private readonly ActivationService $activationService,
        private readonly InternalRequestService $internalRequestService,
        private readonly ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_afterDatabaseOperations(
        string $status,
        string $table,
        int|string $id,
        array $fieldArray,
        DataHandler $dataHandler,
    ): void {
        if (!$this->isRelevantRun($dataHandler)) {
            return;
        }
        if ($table === 'pages') {
            // For an update, $fieldArray holds only the fields that changed.
            if ($status === 'update' && array_key_exists('backend_layout', $fieldArray)) {
                $this->collectPage((int)$id, $dataHandler);
            }
            return;
        }
        if ($table !== 'tt_content') {
            return;
        }
        $uid = MathUtility::canBeInterpretedAsInteger($id)
            ? (int)$id
            : (int)($dataHandler->substNEWwithIDs[$id] ?? 0);
        $this->collectContentElement($uid, $dataHandler);
    }

    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        $this->flush($dataHandler);
    }

    /**
     * Collects the page a content element is moved away from, before the move.
     */
    public function processCmdmap_preProcess(
        string $command,
        string $table,
        int|string $id,
        mixed $value,
        DataHandler $dataHandler,
    ): void {
        if ($table === 'tt_content' && $command === 'move' && $this->isRelevantRun($dataHandler)) {
            $this->collectContentElement((int)$id, $dataHandler);
        }
    }

    /**
     * Collects the page a content element ends up on, or is deleted from.
     */
    public function processCmdmap_postProcess(
        string $command,
        string $table,
        int|string $id,
        mixed $value,
        DataHandler $dataHandler,
    ): void {
        if ($table !== 'tt_content') {
            return;
        }
        if ($command === 'version') {
            // Publishing runs in the editor's workspace but changes live content;
            // $id is the uid of the live record.
            if (!$dataHandler->isImporting) {
                $this->collectContentElement((int)$id, $dataHandler);
            }
            return;
        }
        if (!in_array($command, self::COMMANDS, true) || !$this->isRelevantRun($dataHandler)) {
            return;
        }
        $uid = (int)$id;
        if (in_array($command, ['copy', 'localize', 'copyToLanguage'], true)) {
            // These commands create a new record; the original page is unchanged.
            $uid = (int)($dataHandler->copyMappingArray['tt_content'][$uid] ?? 0);
        }
        $this->collectContentElement($uid, $dataHandler);
    }

    public function processCmdmap_afterFinish(DataHandler $dataHandler): void
    {
        $this->flush($dataHandler);
    }

    private function isRelevantRun(DataHandler $dataHandler): bool
    {
        if ($dataHandler->isImporting) {
            return false;
        }
        return (int)($dataHandler->BE_USER->workspace ?? 0) === 0;
    }

    private function collectContentElement(int $uid, DataHandler $dataHandler): void
    {
        if ($uid <= 0) {
            return;
        }
        $record = $this->fetchContentRecord($uid);
        if ($record === null) {
            return;
        }
        $pageId = (int)$record['pid'];
        $languageId = (int)$record['sys_language_uid'];
        if ($pageId <= 0) {
            return;
        }

        $languageIds = $languageId === -1
            ? $this->internalRequestService->getLanguageIds($pageId)
            : [$languageId];

        $key = spl_object_id($dataHandler);
        foreach ($languageIds as $id) {
            $this->pending[$key][$pageId . ':' . $id] = [$pageId, $id];
        }
    }

    /**
     * Collects a page in its default language and every translation of it.
     */
    private function collectPage(int $uid, DataHandler $dataHandler): void
    {
        if ($uid <= 0) {
            return;
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $rows = $queryBuilder
            ->select('sys_language_uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->and(
                        $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\ParameterType::INTEGER)),
                        $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, \Doctrine\DBAL\ParameterType::INTEGER)),
                    ),
                    $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\ParameterType::INTEGER)),
                ),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, \Doctrine\DBAL\ParameterType::INTEGER)),
            )
            ->executeQuery()
            ->fetchFirstColumn();

        $key = spl_object_id($dataHandler);
        foreach ($rows as $languageId) {
            $this->pending[$key][$uid . ':' . (int)$languageId] = [$uid, (int)$languageId];
        }
    }

    private function flush(DataHandler $dataHandler): void
    {
        $key = spl_object_id($dataHandler);
        $pairs = $this->pending[$key] ?? [];
        unset($this->pending[$key]);

        foreach ($pairs as [$pageId, $languageId]) {
            if (!$this->settingsFactory->fromPageId($pageId)->enableAutoOnSave) {
                continue;
            }
            if (!$this->activationService->isActiveForPageId($pageId)) {
                continue;
            }
            $this->internalRequestService->triggerRecalculation($pageId, $languageId);
        }
    }

    /**
     * @return array{pid: int|string, sys_language_uid: int|string}|null
     */
    private function fetchContentRecord(int $uid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        // Deleted records are wanted here: a deleted element still tells which
        // page it was removed from.
        $queryBuilder->getRestrictions()->removeAll();

        $row = $queryBuilder
            ->select('pid', 'sys_language_uid')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, \Doctrine\DBAL\ParameterType::INTEGER)),
            )
            ->executeQuery()
            ->fetchAssociative();

        return $row !== false ? $row : null;
    }
}
