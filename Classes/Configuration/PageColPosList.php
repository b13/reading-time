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
 * Reads the main-content columns of one page from the Page TSconfig value
 * `tx_readingtime.colPosList` (comma-separated).
 *
 * Page TSconfig is resolved for the page itself, so conditions on the page
 * type or backend layout apply, for example:
 *
 *   [page["backend_layout"] == "pagets__landingpage"]
 *     tx_readingtime.colPosList = 0,3
 *   [END]
 *
 * Returns null when the value is not set, so the site setting applies.
 */
class PageColPosList
{
    /** @return list<int>|null */
    public function get(int $pageId): ?array
    {
        if ($pageId <= 0) {
            return null;
        }
        $tsConfig = BackendUtility::getPagesTSconfig($pageId);
        $raw = trim((string)($tsConfig['tx_readingtime.']['colPosList'] ?? ''));
        if ($raw === '') {
            return null;
        }
        $list = GeneralUtility::intExplode(',', $raw, true);
        return $list !== [] ? $list : null;
    }
}
