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

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Resolves which page doktypes reading time applies to, from the Page TSconfig
 * list `tx_readingtime.doktypes` (comma-separated).
 *
 * This is the single source for both the backend field visibility (via the
 * displayCond on the fields) and the runtime calculation gate. Page TSconfig is
 * merged per page tree, so each site / sitepackage contributes its own doktypes
 * without a central, cross-sitepackage list. An empty/absent value means
 * reading time is active nowhere for that tree.
 */
final class PageDoktypeActivation
{
    /** @return list<int> */
    public function getEnabledDoktypes(int $pageId): array
    {
        $tsConfig = BackendUtility::getPagesTSconfig($pageId);
        $raw = (string)($tsConfig['tx_readingtime.']['doktypes'] ?? '');

        return GeneralUtility::intExplode(',', $raw, true);
    }

    public function isEnabled(int $pageId, int $doktype): bool
    {
        return $doktype > 0 && in_array($doktype, $this->getEnabledDoktypes($pageId), true);
    }
}
