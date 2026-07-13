<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Tests\Functional;

use B13\ReadingTime\Backend\Controller\RecalculateController;
use B13\ReadingTime\Backend\FormEngine\ReadingTimeDisplayCondition;
use B13\ReadingTime\EventListener\RecalculateOnContentChange;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * These classes are instantiated outside constructor injection — the
 * DataHandler hook, the backend AJAX route target and the TCA displayCond are
 * all built through GeneralUtility::makeInstance(). They must therefore be
 * public services so the container can supply their dependencies; otherwise
 * makeInstance falls back to reflection and fails with "Too few arguments".
 */
final class ServiceResolutionTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/reading-time'];

    /**
     * @test
     */
    public function dataHandlerHookResolvesWithDependencies(): void
    {
        // Regression: the save-trigger hook is created by DataHandler via
        // makeInstance() with no arguments and must still receive its 4 deps.
        self::assertInstanceOf(
            RecalculateOnContentChange::class,
            GeneralUtility::makeInstance(RecalculateOnContentChange::class)
        );
    }

    /**
     * @test
     */
    public function backendRouteTargetsResolveWithDependencies(): void
    {
        self::assertInstanceOf(
            RecalculateController::class,
            GeneralUtility::makeInstance(RecalculateController::class)
        );
        self::assertInstanceOf(
            ReadingTimeDisplayCondition::class,
            GeneralUtility::makeInstance(ReadingTimeDisplayCondition::class)
        );
    }
}
