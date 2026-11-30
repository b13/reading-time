<?php

declare(strict_types=1);

use B13\ReadingTime\Middleware\RecalculationRequestAuthenticator;

return [
    'frontend' => [
        'b13/reading-time/recalculation-request' => [
            'target' => RecalculationRequestAuthenticator::class,
            'after' => [
                'typo3/cms-frontend/backend-user-authentication',
            ],
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
        ],
    ],
];
