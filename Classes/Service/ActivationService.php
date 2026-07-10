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
use B13\ReadingTime\Configuration\SettingsFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Single source of truth for whether reading-time handling applies to a page.
 *
 * A page is "active" when its doktype is in the (per-site) enabled list AND —
 * when per-page opt-in is required — its tx_readingtime_enable flag is set.
 */
final class ActivationService
{
    public function __construct(
        private readonly SettingsFactory $settingsFactory,
        private readonly ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param array<string, mixed> $pageRecord A page row with at least doktype and tx_readingtime_enable.
     */
    public function isActive(array $pageRecord, ReadingTimeSettings $settings): bool
    {
        if ($settings->enabledDoktypes === []) {
            return false;
        }

        $doktype = (int)($pageRecord['doktype'] ?? 0);
        if (!in_array($doktype, $settings->enabledDoktypes, true)) {
            return false;
        }

        if ($settings->requirePerPageOptIn && (int)($pageRecord['tx_readingtime_enable'] ?? 0) !== 1) {
            return false;
        }

        return true;
    }

    public function isActiveForPageId(int $pageId): bool
    {
        $record = $this->fetchPage($pageId);
        return $record !== null && $this->isActive($record, $this->settingsFactory->fromPageId($pageId));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fetchPage(int $pageId): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();

        $row = $queryBuilder
            ->select('uid', 'doktype', 'sys_language_uid', 'tx_readingtime_enable', 'tx_readingtime_manual', 'tx_readingtime_minutes', 'tx_readingtime_words')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageId, \Doctrine\DBAL\ParameterType::INTEGER)),
            )
            ->executeQuery()
            ->fetchAssociative();

        return $row !== false ? $row : null;
    }
}
