<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

defined('TYPO3') or die();

(static function (): void {
    $ll = 'LLL:EXT:reading_time/Resources/Private/Language/locallang_db.xlf:';

    // The fields are registered on all page types; this displayCond decides
    // where they actually show, from the Page TSconfig list
    // tx_readingtime.doktypes — so the "where" is a per-site / per-sitepackage
    // concern, not a global list in the extension configuration.
    $condition = \B13\ReadingTime\Backend\FormEngine\ReadingTimeDisplayCondition::class;
    $displayCond = 'USER:' . $condition . '->isActive';
    // The per-page opt-in checkbox only makes sense where opt-in is required;
    // otherwise it is a no-op control and only confuses editors.
    $optInDisplayCond = 'USER:' . $condition . '->isOptInVisible';

    $columns = [
        'tx_readingtime_enable' => [
            'exclude' => true,
            'label' => $ll . 'pages.tx_readingtime_enable',
            'description' => $ll . 'pages.tx_readingtime_enable.description',
            'displayCond' => $optInDisplayCond,
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
            ],
        ],
        'tx_readingtime_manual' => [
            'exclude' => true,
            'label' => $ll . 'pages.tx_readingtime_manual',
            'description' => $ll . 'pages.tx_readingtime_manual.description',
            'displayCond' => $displayCond,
            'onChange' => 'reload',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
            ],
        ],
        // Single minutes field. The custom render type renders it read-only
        // while the manual switch is off and editable once it is on; the
        // onChange=reload on the switch above re-renders the form so the
        // read-only state follows the flag.
        'tx_readingtime_minutes' => [
            'exclude' => true,
            'label' => $ll . 'pages.tx_readingtime_minutes',
            'description' => $ll . 'pages.tx_readingtime_minutes.description',
            'displayCond' => $displayCond,
            'config' => [
                'type' => 'number',
                'size' => 10,
                'range' => ['lower' => 0],
                'default' => 0,
                'renderType' => 'readingTimeRecalculateButton',
            ],
        ],
        'tx_readingtime_words' => [
            'exclude' => true,
            'label' => $ll . 'pages.tx_readingtime_words',
            'description' => $ll . 'pages.tx_readingtime_words.description',
            'displayCond' => $displayCond,
            'config' => [
                'type' => 'number',
                'readOnly' => true,
            ],
        ],
        'tx_readingtime_calculated_at' => [
            'exclude' => true,
            'label' => $ll . 'pages.tx_readingtime_calculated_at',
            'displayCond' => $displayCond,
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
            ],
        ],
    ];

    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTCAcolumns('pages', $columns);

    // Palette grouping the reading-time fields.
    $GLOBALS['TCA']['pages']['palettes']['reading_time'] = [
        'label' => $ll . 'pages.palette.reading_time',
        'showitem' => implode(',', [
            'tx_readingtime_enable',
            '--linebreak--',
            'tx_readingtime_manual',
            '--linebreak--',
            'tx_readingtime_minutes',
            'tx_readingtime_words',
            '--linebreak--',
            'tx_readingtime_calculated_at',
        ]),
    ];

    // Add the palette to the existing Metadata tab of every page type, after
    // the core metadata palettes. Placing it in a shared tab (rather than a new
    // one inserted mid-showitem) avoids splitting the General tab. The
    // displayCond on the fields collapses the palette on pages whose doktype is
    // not listed in tx_readingtime.doktypes, so it shows only where it applies.
    // If a project's page type has no "editorial" metadata palette, TYPO3
    // appends the palette to the end of that type's showitem instead.
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addToAllTCAtypes(
        'pages',
        '--palette--;;reading_time',
        '',
        'after:--palette--;;editorial'
    );
})();
