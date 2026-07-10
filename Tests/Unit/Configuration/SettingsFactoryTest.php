<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Tests\Unit\Configuration;

use B13\ReadingTime\Configuration\ExtensionConfiguration;
use B13\ReadingTime\Configuration\ReadingTimeSettings;
use B13\ReadingTime\Configuration\SettingsFactory;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration as CoreExtensionConfiguration;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SettingsFactoryTest extends UnitTestCase
{
    /**
     * @param array<string, mixed> $globals Extension-configuration overrides.
     */
    private function factory(array $globals = []): SettingsFactory
    {
        $coreConfig = $this->createMock(CoreExtensionConfiguration::class);
        $coreConfig->method('get')->willReturnCallback(
            static function (string $ext, string $path) use ($globals): mixed {
                if (array_key_exists($path, $globals)) {
                    return $globals[$path];
                }
                throw new ExtensionConfigurationPathDoesNotExistException();
            }
        );

        return new SettingsFactory(
            new ExtensionConfiguration($coreConfig),
            $this->createMock(SiteFinder::class),
        );
    }

    /**
     * @param array<string, mixed> $tree The readingTime settings subtree.
     */
    private function site(array $tree): Site
    {
        return new Site('test', 1, [], SiteSettings::createFromSettingsTree(['readingTime' => $tree]));
    }

    /**
     * @test
     */
    public function fromGlobalsUsesExtensionConfigurationDefaults(): void
    {
        $settings = $this->factory(['wordsPerMinute' => '250', 'enabledDoktypes' => '11,24'])->fromGlobals();

        self::assertSame(250, $settings->wordsPerMinute);
        self::assertSame([11, 24], $settings->enabledDoktypes);
        self::assertSame(ReadingTimeSettings::MODE_TYPOSCRIPT, $settings->extractionMode);
        self::assertSame([0], $settings->colPosList);
    }

    /**
     * @test
     */
    public function siteSettingsOverrideGlobals(): void
    {
        $settings = $this->factory(['wordsPerMinute' => '200'])->fromSite(
            $this->site(['wordsPerMinute' => 300, 'colPosList' => '1,0', 'enabledDoktypes' => '5'])
        );

        self::assertSame(300, $settings->wordsPerMinute);
        self::assertSame([1, 0], $settings->colPosList);
        self::assertSame([5], $settings->enabledDoktypes);
    }

    /**
     * @test
     */
    public function emptySiteDoktypesFallBackToGlobalList(): void
    {
        // The site ships reading-time settings but no doktype list of its own;
        // the global TCA list must fill in so the calculation still runs.
        $settings = $this->factory(['enabledDoktypes' => '11,24'])->fromSite(
            $this->site(['wordsPerMinute' => 300, 'enabledDoktypes' => ''])
        );

        self::assertSame(300, $settings->wordsPerMinute);
        self::assertSame([11, 24], $settings->enabledDoktypes);
    }
}
