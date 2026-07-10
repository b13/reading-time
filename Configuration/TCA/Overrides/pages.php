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
    $displayCond = 'USER:' . \B13\ReadingTime\Backend\FormEngine\ReadingTimeDisplayCondition::class . '->isActive';

    $columns = [
        'tx_readingtime_enable' => [
            'exclude' => true,
            'label' => $ll . 'pages.tx_readingtime_enable',
            'description' => $ll . 'pages.tx_readingtime_enable.description',
            'displayCond' => $displayCond,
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

    // Register the tab on ALL page types. The displayCond on the fields (above)
    // collapses the whole palette/tab on pages whose doktype is not listed in
    // the Page TSconfig tx_readingtime.doktypes, so nothing shows there.
    $tab = '--div--;' . $ll . 'pages.tab.reading_time,--palette--;;reading_time';
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addToAllTCAtypes('pages', $tab, '', 'after:title');
})();
