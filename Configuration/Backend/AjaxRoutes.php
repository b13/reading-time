<?php

declare(strict_types=1);

use B13\ReadingTime\Backend\Controller\RecalculateController;

/**
 * Backend AJAX route behind the "recalculate reading time" button on the page
 * properties form. POST only: it triggers a calculation and may write.
 */
return [
    'reading_time_recalculate' => [
        'path' => '/reading-time/recalculate',
        'methods' => ['POST'],
        'target' => RecalculateController::class . '::recalculateAction',
    ],
];
