<?php
$EM_CONF[$_EXTKEY] = [
    'title' => 'Reading Time',
    'description' => 'Calculates and persists a per-page reading time from the rendered main content, with a protected manual override.',
    'category' => 'fe',
    'author' => 'David Steeb',
    'author_email' => 'typo3@b13.com',
    'author_company' => 'b13 GmbH',
    'state' => 'alpha',
    'version' => '0.1.0',
    'constraints' => [
        'depends' => ['typo3' => '13.4.0-14.99.99'],
        'conflicts' => [],
        'suggests' => [],
    ],
];
