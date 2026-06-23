<?php
declare(strict_types=1);

use B13\ReadingTime\Backend\Controller\RecalculateController;

/**
 * Backend AJAX route powering the "recalculate reading time" button on the
 * page properties form. Available in TYPO3 v13 and v14.
 */
return [
    'reading_time_recalculate' => [
        'path' => '/reading-time/recalculate',
        'target' => RecalculateController::class . '::recalculateAction',
    ],
];
