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

    $columns = [
        'tx_readingtime_enable' => [
            'exclude' => true,
            'label' => $ll . 'pages.tx_readingtime_enable',
            'description' => $ll . 'pages.tx_readingtime_enable.description',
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
            'config' => [
                'type' => 'number',
                'readOnly' => true,
            ],
        ],
        'tx_readingtime_calculated_at' => [
            'exclude' => true,
            'label' => $ll . 'pages.tx_readingtime_calculated_at',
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

    // Doktype scoping: the fields are only registered in the showitem of the
    // configured doktypes, so on unrelated page types they never appear.
    // The integrator lists the article doktype(s) in the extension configuration
    // and mirrors them here, or overrides this in a project TCA override.
    $tab = '--div--;' . $ll . 'pages.tab.reading_time,--palette--;;reading_time';

    $enabledDoktypes = [];
    try {
        $raw = \TYPO3\CMS\Core\Utility\GeneralUtility::makeInstance(
            \TYPO3\CMS\Core\Configuration\ExtensionConfiguration::class
        )->get('reading_time', 'enabledDoktypes');
        $enabledDoktypes = \TYPO3\CMS\Core\Utility\GeneralUtility::intExplode(',', (string)$raw, true);
    } catch (\Throwable) {
        // Extension not configured yet — fall back to no doktypes.
    }

    foreach ($enabledDoktypes as $doktype) {
        \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addToAllTCAtypes(
            'pages',
            $tab,
            (string)$doktype,
            'after:title'
        );
    }
})();
