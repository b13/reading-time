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
    // Register the custom FormEngine render type that renders the
    // "recalculate reading time" button next to the minutes field.
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1718000000] = [
        'nodeName' => 'readingTimeRecalculateButton',
        'priority' => 40,
        'class' => \B13\ReadingTime\Backend\FormEngine\RecalculateButtonElement::class,
    ];

    // Cache holding the most recently calculated result per page+language.
    // Uses a persistent file backend so the value computed during the internal
    // frontend subrequest survives into the backend AJAX process that reads it
    // back as the "suggested" value (see RecalculateController). The TypoScript
    // for extraction mode A now ships as a site set (Configuration/Sets).
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['reading_time'] ??= [
        'frontend' => \TYPO3\CMS\Core\Cache\Frontend\VariableFrontend::class,
        'backend' => \TYPO3\CMS\Core\Cache\Backend\SimpleFileBackend::class,
    ];

    // Save trigger: recalculate the reading time of a page when its content changes.
    // The DataHandler hook is available in both v13 and v14; the listener wraps it so
    // a future migration to a PSR-14 event stays contained.
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][1718000000]
        = \B13\ReadingTime\EventListener\RecalculateOnContentChange::class;
})();
