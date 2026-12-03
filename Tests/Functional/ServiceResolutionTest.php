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
use B13\ReadingTime\Backend\FormEngine\RecalculateButtonElement;
use B13\ReadingTime\Hooks\DataHandlerHook;
use B13\ReadingTime\Middleware\RecalculationRequestAuthenticator;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * These classes are instantiated outside constructor injection — the
 * DataHandler hook, the backend AJAX route target, the TCA displayCond and the
 * FormEngine element are all built through GeneralUtility::makeInstance(). They must therefore be
 * public services so the container can supply their dependencies; otherwise
 * makeInstance falls back to reflection and fails with "Too few arguments".
 */
final class ServiceResolutionTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/reading-time'];

    #[Test]
    public function dataHandlerHookResolvesWithDependencies(): void
    {
        // Regression: the save-trigger hook is created by DataHandler via
        // makeInstance() with no arguments and must still receive its 4 deps.
        self::assertInstanceOf(
            DataHandlerHook::class,
            GeneralUtility::makeInstance(DataHandlerHook::class)
        );
    }

    #[Test]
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

    #[Test]
    public function formEngineElementGetsItsNodeFactoryInjected(): void
    {
        // Regression: FormEngine builds the element with makeInstance() and
        // relies on the container to call injectNodeFactory(). Without it, the
        // page properties form fails with an uninitialized $nodeFactory.
        $element = GeneralUtility::makeInstance(RecalculateButtonElement::class);
        $property = new \ReflectionProperty($element, 'nodeFactory');

        self::assertTrue($property->isInitialized($element));
        self::assertNotSame($element, GeneralUtility::makeInstance(RecalculateButtonElement::class));
    }

    #[Test]
    public function middlewareResolvesFromTheContainer(): void
    {
        self::assertInstanceOf(
            RecalculationRequestAuthenticator::class,
            $this->get(RecalculationRequestAuthenticator::class)
        );
    }

    #[Test]
    public function recalculateCommandIsRegistered(): void
    {
        self::assertTrue($this->get(CommandRegistry::class)->has('reading-time:recalculate'));
    }
}
