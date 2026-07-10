<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Backend\FormEngine;

use B13\ReadingTime\Configuration\PageDoktypeActivation;

/**
 * TCA displayCond (USER type) that shows the reading-time fields only on pages
 * whose doktype is listed in the Page TSconfig `tx_readingtime.doktypes`.
 *
 * The fields are registered on all page types; this condition — not a static
 * doktype list in TCA — decides where they actually appear, so the "where"
 * stays a per-site / per-sitepackage Page TSconfig concern.
 */
final class ReadingTimeDisplayCondition
{
    public function __construct(
        private readonly PageDoktypeActivation $doktypeActivation,
    ) {
    }

    /**
     * @param array{record?: array<string, mixed>} $parameters
     */
    public function isActive(array $parameters): bool
    {
        $record = $parameters['record'] ?? [];

        $doktypeValue = $record['doktype'] ?? 0;
        // FormEngine may present a select value as an array.
        $doktype = (int)(is_array($doktypeValue) ? ($doktypeValue[0] ?? 0) : $doktypeValue);

        // Existing page: use its own id; new page: inherit the parent's tree.
        $uid = (int)($record['uid'] ?? 0);
        $pageId = $uid > 0 ? $uid : (int)($record['pid'] ?? 0);

        return $this->doktypeActivation->isEnabled($pageId, $doktype);
    }
}
