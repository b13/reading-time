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
use B13\ReadingTime\Configuration\SettingsFactory;

/**
 * TCA displayCond (USER type) for the reading-time fields.
 *
 * The fields are registered on all page types; these conditions — not a static
 * doktype list in TCA — decide where they actually appear, so the "where" stays
 * a per-site / per-sitepackage Page TSconfig concern.
 */
final class ReadingTimeDisplayCondition
{
    public function __construct(
        private readonly PageDoktypeActivation $doktypeActivation,
        private readonly SettingsFactory $settingsFactory,
    ) {
    }

    /**
     * Shown when the page's doktype is listed in tx_readingtime.doktypes.
     *
     * @param array{record?: array<string, mixed>} $parameters
     */
    public function isActive(array $parameters): bool
    {
        [$pageId, $doktype] = $this->resolve($parameters);

        return $this->doktypeActivation->isEnabled($pageId, $doktype);
    }

    /**
     * Shown only when the doktype is active AND per-page opt-in is required for
     * the page's site — otherwise the opt-in checkbox would be a no-op control.
     *
     * @param array{record?: array<string, mixed>} $parameters
     */
    public function isOptInVisible(array $parameters): bool
    {
        [$pageId, $doktype] = $this->resolve($parameters);

        return $this->doktypeActivation->isEnabled($pageId, $doktype)
            && $this->settingsFactory->fromPageId($pageId)->requirePerPageOptIn;
    }

    /**
     * @param array{record?: array<string, mixed>} $parameters
     * @return array{0: int, 1: int} [pageId, doktype]
     */
    private function resolve(array $parameters): array
    {
        $record = $parameters['record'] ?? [];

        $doktypeValue = $record['doktype'] ?? 0;
        // FormEngine may present a select value as an array.
        $doktype = (int)(is_array($doktypeValue) ? ($doktypeValue[0] ?? 0) : $doktypeValue);

        // Existing page: use its own id; new page: inherit the parent's tree.
        $uid = (int)($record['uid'] ?? 0);
        $pageId = $uid > 0 ? $uid : (int)($record['pid'] ?? 0);

        return [$pageId, $doktype];
    }
}
