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

use B13\ReadingTime\Configuration\PageDoktypeActivation;
use B13\ReadingTime\Configuration\ReadingTimeSettings;
use B13\ReadingTime\Configuration\SettingsFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Single source of truth for whether reading-time handling applies to a page.
 *
 * A page is "active" when its doktype is listed in the Page TSconfig
 * `tx_readingtime.doktypes` AND — when per-page opt-in is required — its
 * tx_readingtime_enable flag is set.
 */
final class ActivationService
{
    private const PAGE_FIELDS = [
        'uid',
        'doktype',
        'sys_language_uid',
        'tx_readingtime_enable',
        'tx_readingtime_manual',
        'tx_readingtime_minutes',
        'tx_readingtime_words',
        'tx_readingtime_calculated_at',
        'l10n_parent',
    ];

    public function __construct(
        private readonly SettingsFactory $settingsFactory,
        private readonly PageDoktypeActivation $doktypeActivation,
        private readonly ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param array<string, mixed> $pageRecord A page row with at least uid, doktype and tx_readingtime_enable.
     */
    public function isActive(array $pageRecord, ReadingTimeSettings $settings): bool
    {
        $pageId = (int)($pageRecord['uid'] ?? 0);
        $doktype = (int)($pageRecord['doktype'] ?? 0);
        if (!$this->doktypeActivation->isEnabled($pageId, $doktype)) {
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
            ->select(...self::PAGE_FIELDS)
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageId, \Doctrine\DBAL\ParameterType::INTEGER)),
            )
            ->executeQuery()
            ->fetchAssociative();

        return $row !== false ? $row : null;
    }

    /**
     * Fetches the page row for a specific language. Reading-time values live on
     * the translated row, so language > 0 resolves the translation of $pageId
     * (l10n_parent = $pageId, sys_language_uid = $languageId) rather than the
     * default-language row.
     *
     * @return array<string, mixed>|null
     */
    public function fetchLocalizedPage(int $pageId, int $languageId): ?array
    {
        if ($languageId === 0) {
            return $this->fetchPage($pageId);
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();

        $row = $queryBuilder
            ->select(...self::PAGE_FIELDS)
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($pageId, \Doctrine\DBAL\ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, \Doctrine\DBAL\ParameterType::INTEGER)),
                // Live, not deleted: a deleted translation or a workspace version
                // must never receive or provide the value.
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, \Doctrine\DBAL\ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, \Doctrine\DBAL\ParameterType::INTEGER)),
            )
            ->orderBy('uid')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $row !== false ? $row : null;
    }
}
