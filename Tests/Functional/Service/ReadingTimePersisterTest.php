<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Tests\Functional\Service;

use B13\ReadingTime\Dto\ReadingTimeResult;
use B13\ReadingTime\Service\ReadingTimePersister;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ReadingTimePersisterTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/reading-time'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
    }

    private function getPersister(): ReadingTimePersister
    {
        return $this->get(ReadingTimePersister::class);
    }

    private function fetchMinutes(int $uid): int
    {
        $row = $this->getConnectionPool()
            ->getConnectionForTable('pages')
            ->select(['tx_readingtime_minutes', 'tx_readingtime_words'], 'pages', ['uid' => $uid])
            ->fetchAssociative();
        return (int)($row['tx_readingtime_minutes'] ?? -1);
    }

    #[Test]
    public function writesMinutesWhenManualFlagIsOff(): void
    {
        $written = $this->getPersister()->persist(1, 0, new ReadingTimeResult(5, 900), 1_700_000_000);
        self::assertTrue($written);
        self::assertSame(5, $this->fetchMinutes(1));
    }

    #[Test]
    public function neverOverwritesMinutesWhenManualFlagIsOn(): void
    {
        $written = $this->getPersister()->persist(2, 0, new ReadingTimeResult(99, 18000), 1_700_000_000);
        self::assertFalse($written);
        // Page 2 keeps its manually set value of 7.
        self::assertSame(7, $this->fetchMinutes(2));
    }

    #[Test]
    public function refreshesTransparencyFieldsEvenWhenManual(): void
    {
        $this->getPersister()->persist(2, 0, new ReadingTimeResult(99, 18000), 1_700_000_000);
        $row = $this->getConnectionPool()
            ->getConnectionForTable('pages')
            ->select(['tx_readingtime_words', 'tx_readingtime_calculated_at'], 'pages', ['uid' => 2])
            ->fetchAssociative();
        self::assertSame(18000, (int)$row['tx_readingtime_words']);
        self::assertSame(1_700_000_000, (int)$row['tx_readingtime_calculated_at']);
    }

    #[Test]
    public function doesNotRewriteUnchangedMinutes(): void
    {
        // Page 1 already at 0 words / 0 minutes; calculating 0 again must not
        // report a write and must not touch the row at all (no calculated_at).
        $written = $this->getPersister()->persist(1, 0, new ReadingTimeResult(0, 0), 1_700_000_000);
        self::assertFalse($written);
        $row = $this->getConnectionPool()
            ->getConnectionForTable('pages')
            ->select(['tx_readingtime_calculated_at'], 'pages', ['uid' => 1])
            ->fetchAssociative();
        self::assertSame(0, (int)$row['tx_readingtime_calculated_at'], 'Nothing changed, so no write (calculated_at untouched).');
    }

    #[Test]
    public function writesToTheTranslationRowForALanguage(): void
    {
        // Page 1 has a translation (uid 10, sys_language_uid 1, l10n_parent 1).
        $written = $this->getPersister()->persist(1, 1, new ReadingTimeResult(8, 1500), 1_700_000_000);
        self::assertTrue($written);
        // The translated row receives the value...
        self::assertSame(8, $this->fetchMinutes(10));
        // ...and the default-language row stays untouched.
        self::assertSame(0, $this->fetchMinutes(1));
        // A deleted translation of the same page (uid 9) is never written to.
        $deleted = $this->getConnectionPool()
            ->getConnectionForTable('pages')
            ->executeQuery('SELECT tx_readingtime_minutes FROM pages WHERE uid = 9')
            ->fetchOne();
        self::assertSame(0, (int)$deleted);
    }
}
