<?php
declare(strict_types=1);

/**
 * Maps the @b13/reading-time/* import specifier to the extension's public
 * JavaScript so the FormEngine button element can load its ES module.
 */
return [
    'dependencies' => ['backend'],
    'imports' => [
        '@b13/reading-time/' => 'EXT:reading_time/Resources/Public/JavaScript/',
    ],
];
