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

use B13\ReadingTime\Dto\ReadingTimeResult;
use B13\ReadingTime\Service\ResultCache;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\TransientMemoryBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ResultCacheTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private function buildCache(): ResultCache
    {
        // TYPO3 v13 still requires the application context as first argument,
        // v14 removed it.
        $requiresContext = (new \ReflectionMethod(TransientMemoryBackend::class, '__construct'))
            ->getNumberOfRequiredParameters() > 0;
        $backend = $requiresContext ? new TransientMemoryBackend('Testing') : new TransientMemoryBackend();
        $frontend = new VariableFrontend('reading_time', $backend);
        $backend->setCache($frontend);

        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->method('getCache')->with('reading_time')->willReturn($frontend);

        return new ResultCache($cacheManager);
    }

    #[Test]
    public function storedResultIsReturnedForSamePageAndLanguage(): void
    {
        $cache = $this->buildCache();
        $cache->store(42, 1, new ReadingTimeResult(6, 1100));

        $result = $cache->fetch(42, 1);
        self::assertInstanceOf(ReadingTimeResult::class, $result);
        self::assertSame(6, $result->minutes);
        self::assertSame(1100, $result->words);
    }

    #[Test]
    public function fetchReturnsNullForUnknownPage(): void
    {
        self::assertNull($this->buildCache()->fetch(99, 0));
    }

    #[Test]
    public function resultsAreKeyedPerLanguage(): void
    {
        $cache = $this->buildCache();
        $cache->store(42, 0, new ReadingTimeResult(3, 500));
        $cache->store(42, 1, new ReadingTimeResult(9, 1700));

        self::assertSame(3, $cache->fetch(42, 0)?->minutes);
        self::assertSame(9, $cache->fetch(42, 1)?->minutes);
    }
}
