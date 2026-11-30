<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Tests\Unit\Http;

use B13\ReadingTime\Http\RecalculationToken;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class RecalculationTokenTest extends UnitTestCase
{
    private const NOW = 1_800_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'reading-time-test-key';
    }

    private function token(): RecalculationToken
    {
        return new RecalculationToken(new HashService());
    }

    #[Test]
    public function aFreshTokenVerifiesToItsPageAndLanguage(): void
    {
        $token = $this->token()->create(12, 1, self::NOW);
        $request = $this->token()->verify($token, self::NOW + 5);

        self::assertNotNull($request);
        self::assertTrue($request->matches(12, 1));
        self::assertFalse($request->matches(12, 0));
    }

    #[Test]
    public function anExpiredTokenIsRejected(): void
    {
        $token = $this->token()->create(12, 0, self::NOW);
        self::assertNull($this->token()->verify($token, self::NOW + RecalculationToken::LIFETIME + RecalculationToken::CLOCK_SKEW + 1));
    }

    #[Test]
    public function aSmallClockDifferenceIsTolerated(): void
    {
        $token = $this->token()->create(12, 0, self::NOW + 30);
        self::assertNotNull($this->token()->verify($token, self::NOW));
    }

    #[Test]
    public function aTokenFromTooFarInTheFutureIsRejected(): void
    {
        $token = $this->token()->create(12, 0, self::NOW + 3600);
        self::assertNull($this->token()->verify($token, self::NOW));
    }

    #[Test]
    public function aTokenForAnotherPageIsRejected(): void
    {
        $token = $this->token()->create(12, 0, self::NOW);
        $forged = preg_replace('/^12\./', '13.', $token);
        self::assertNull($this->token()->verify((string)$forged, self::NOW));
    }

    #[Test]
    public function aTokenSignedWithAnotherKeyIsRejected(): void
    {
        $token = $this->token()->create(12, 0, self::NOW);
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'another-installation';
        self::assertNull($this->token()->verify($token, self::NOW));
    }

    #[Test]
    public function malformedTokensAreRejected(): void
    {
        foreach (['', 'abc', '12.0.1800000060', '12.0.x.deadbeef', '0.0.1800000060.' . str_repeat('a', 40)] as $token) {
            self::assertNull($this->token()->verify($token, self::NOW), $token);
        }
    }
}
