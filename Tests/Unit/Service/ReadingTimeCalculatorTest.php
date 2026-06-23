<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Tests\Unit\Service;

use B13\ReadingTime\Configuration\ExtensionConfiguration;
use B13\ReadingTime\Service\ReadingTimeCalculator;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration as CoreExtensionConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ReadingTimeCalculatorTest extends UnitTestCase
{
    /**
     * Builds a calculator backed by configuration that returns the given
     * overrides and otherwise falls back to the documented defaults.
     *
     * @param array<string, mixed> $overrides
     */
    private function buildCalculator(array $overrides = []): ReadingTimeCalculator
    {
        $coreConfig = $this->createMock(CoreExtensionConfiguration::class);
        $coreConfig->method('get')->willReturnCallback(
            static function (string $ext, string $path) use ($overrides): mixed {
                if (array_key_exists($path, $overrides)) {
                    return $overrides[$path];
                }
                throw new ExtensionConfigurationPathDoesNotExistException();
            }
        );

        return new ReadingTimeCalculator(new ExtensionConfiguration($coreConfig));
    }

    /**
     * @test
     */
    public function countsWordsMultibyteSafe(): void
    {
        $calculator = $this->buildCalculator();
        self::assertSame(4, $calculator->countWords("Schöne   grüße aus\tStuttgart"));
        self::assertSame(0, $calculator->countWords("   \n\t  "));
        self::assertSame(2, $calculator->countWords('日本語 テスト'));
    }

    /**
     * @test
     */
    public function emptyTextWithoutImagesYieldsZero(): void
    {
        $result = $this->buildCalculator()->calculate('');
        self::assertSame(0, $result->minutes);
        self::assertSame(0, $result->words);
    }

    /**
     * @test
     */
    public function shortTextIsRaisedToMinimumMinutes(): void
    {
        // 10 words at 200 wpm = 3 seconds → ceil to 1 minute floor.
        $result = $this->buildCalculator()->calculate('one two three four five six seven eight nine ten');
        self::assertSame(10, $result->words);
        self::assertSame(1, $result->minutes);
    }

    /**
     * @test
     */
    public function roundsUpToWholeMinutes(): void
    {
        // 250 words at 200 wpm = 75 seconds → ceil to 2 minutes.
        $text = implode(' ', array_fill(0, 250, 'word'));
        $result = $this->buildCalculator()->calculate($text);
        self::assertSame(250, $result->words);
        self::assertSame(2, $result->minutes);
    }

    /**
     * @test
     */
    public function honoursConfiguredWordsPerMinute(): void
    {
        $text = implode(' ', array_fill(0, 300, 'word'));
        // 300 words at 300 wpm = 60 seconds → 1 minute.
        $result = $this->buildCalculator(['wordsPerMinute' => 300])->calculate($text);
        self::assertSame(1, $result->minutes);
    }

    /**
     * @test
     */
    public function addsImageSurchargeWhenConfigured(): void
    {
        // 200 words = 60s, plus 3 images * 12s = 36s → 96s → ceil to 2 minutes.
        $text = implode(' ', array_fill(0, 200, 'word'));
        $result = $this->buildCalculator(['imageSeconds' => 12])->calculate($text, 3);
        self::assertSame(2, $result->minutes);
    }

    /**
     * @test
     */
    public function imagesAloneStillProduceMinimumMinutes(): void
    {
        $result = $this->buildCalculator(['imageSeconds' => 12])->calculate('', 2);
        self::assertSame(0, $result->words);
        self::assertSame(1, $result->minutes);
    }
}
