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
use B13\ReadingTime\Configuration\PageColPosList;
use B13\ReadingTime\Configuration\ReadingTimeSettings;
use B13\ReadingTime\Configuration\SettingsFactory;
use PHPUnit\Framework\Attributes\Test;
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
     * @param list<int>|null $pageColPosList Page TSconfig value of every page.
     */
    private function factory(array $globals = [], ?array $pageColPosList = null, ?Site $site = null): SettingsFactory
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

        $siteFinder = $this->createMock(SiteFinder::class);
        if ($site !== null) {
            $siteFinder->method('getSiteByPageId')->willReturn($site);
        }
        $pageColPos = $this->createMock(PageColPosList::class);
        $pageColPos->method('get')->willReturn($pageColPosList);

        return new SettingsFactory(
            new ExtensionConfiguration($coreConfig),
            $siteFinder,
            $pageColPos,
        );
    }

    /**
     * @param array<string, mixed> $tree The readingTime settings subtree.
     */
    private function site(array $tree): Site
    {
        return new Site('test', 1, [], SiteSettings::createFromSettingsTree(['readingTime' => $tree]));
    }

    #[Test]
    public function fromGlobalsUsesExtensionConfigurationDefaults(): void
    {
        $settings = $this->factory(['wordsPerMinute' => '250'])->fromGlobals();

        self::assertSame(250, $settings->wordsPerMinute);
        self::assertSame(ReadingTimeSettings::MODE_TYPOSCRIPT, $settings->extractionMode);
        self::assertSame([0], $settings->colPosList);
    }

    #[Test]
    public function siteSettingsOverrideGlobals(): void
    {
        $settings = $this->factory(['wordsPerMinute' => '200'])->fromSite(
            $this->site(['wordsPerMinute' => 300, 'colPosList' => '1,0', 'requirePerPageOptIn' => true])
        );

        self::assertSame(300, $settings->wordsPerMinute);
        self::assertSame([1, 0], $settings->colPosList);
        self::assertTrue($settings->requirePerPageOptIn);
    }

    #[Test]
    public function fallsBackToDefaultsForValuesTheSiteDoesNotSet(): void
    {
        // The site only overrides wordsPerMinute; everything else uses the
        // extension-configuration / documented defaults.
        $settings = $this->factory()->fromSite($this->site(['wordsPerMinute' => 300]));

        self::assertSame(300, $settings->wordsPerMinute);
        self::assertSame([0], $settings->colPosList);
        self::assertSame(1, $settings->minMinutes);
    }

    #[Test]
    public function pageTsConfigColumnsWinOverTheSiteSetting(): void
    {
        $site = $this->site(['colPosList' => '0', 'wordsPerMinute' => 300]);
        $settings = $this->factory([], [3, 0], $site)->fromPageId(5);

        self::assertSame([3, 0], $settings->colPosList);
        self::assertSame(300, $settings->wordsPerMinute);
    }

    #[Test]
    public function siteColumnsApplyWithoutPageTsConfig(): void
    {
        $site = $this->site(['colPosList' => '1,0']);
        $settings = $this->factory([], null, $site)->fromPageId(5);

        self::assertSame([1, 0], $settings->colPosList);
    }

    #[Test]
    public function fromSiteIgnoresPageTsConfig(): void
    {
        $settings = $this->factory([], [3])->fromSite($this->site(['colPosList' => '0']));

        self::assertSame([0], $settings->colPosList);
    }
}
