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

use B13\ReadingTime\Configuration\ReadingTimeSettings;
use B13\ReadingTime\Service\ReadingTimeCalculator;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ReadingTimeCalculatorTest extends UnitTestCase
{
    private function calculator(): ReadingTimeCalculator
    {
        return new ReadingTimeCalculator();
    }

    /**
     * Reading-time settings with the documented defaults and optional overrides.
     *
     * @param array{wordsPerMinute?: int, minMinutes?: int, imageSeconds?: int} $overrides
     */
    private function settings(array $overrides = []): ReadingTimeSettings
    {
        return new ReadingTimeSettings(
            wordsPerMinute: $overrides['wordsPerMinute'] ?? 200,
            minMinutes: $overrides['minMinutes'] ?? 1,
            imageSeconds: $overrides['imageSeconds'] ?? 0,
            extractionMode: ReadingTimeSettings::MODE_TYPOSCRIPT,
            cssSelector: 'main',
            colPosList: [0],
            enableAutoOnSave: true,
            requirePerPageOptIn: false,
            enabledDoktypes: [],
        );
    }

    /**
     * @test
     */
    public function countsWordsMultibyteSafe(): void
    {
        $calculator = $this->calculator();
        self::assertSame(4, $calculator->countWords("Schöne   grüße aus\tStuttgart"));
        self::assertSame(0, $calculator->countWords("   \n\t  "));
        self::assertSame(2, $calculator->countWords('日本語 テスト'));
    }

    /**
     * @test
     */
    public function emptyTextWithoutImagesYieldsZero(): void
    {
        $result = $this->calculator()->calculate('', $this->settings());
        self::assertSame(0, $result->minutes);
        self::assertSame(0, $result->words);
    }

    /**
     * @test
     */
    public function shortTextIsRaisedToMinimumMinutes(): void
    {
        // 10 words at 200 wpm = 3 seconds → ceil to 1 minute floor.
        $result = $this->calculator()->calculate('one two three four five six seven eight nine ten', $this->settings());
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
        $result = $this->calculator()->calculate($text, $this->settings());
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
        $result = $this->calculator()->calculate($text, $this->settings(['wordsPerMinute' => 300]));
        self::assertSame(1, $result->minutes);
    }

    /**
     * @test
     */
    public function addsImageSurchargeWhenConfigured(): void
    {
        // 200 words = 60s, plus 3 images * 12s = 36s → 96s → ceil to 2 minutes.
        $text = implode(' ', array_fill(0, 200, 'word'));
        $result = $this->calculator()->calculate($text, $this->settings(['imageSeconds' => 12]), 3);
        self::assertSame(2, $result->minutes);
    }

    /**
     * @test
     */
    public function imagesAloneStillProduceMinimumMinutes(): void
    {
        $result = $this->calculator()->calculate('', $this->settings(['imageSeconds' => 12]), 2);
        self::assertSame(0, $result->words);
        self::assertSame(1, $result->minutes);
    }
}
