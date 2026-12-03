<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Tests\Functional\Backend\Controller;

use B13\ReadingTime\Backend\Controller\RecalculateController;
use B13\ReadingTime\Dto\ReadingTimeResult;
use B13\ReadingTime\Service\ResultCache;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Covers the controller's response mapping: persisted minutes vs. the freshly
 * computed suggestion the render listener caches. The internal subrequest is a
 * no-op here (no site configured, so triggerRecalculation returns false), which
 * lets us assert the read-back/mapping in isolation by pre-seeding the cache.
 */
final class RecalculateControllerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/reading-time'];

    protected function setUp(): void
    {
        parent::setUp();
        // The fixture pages carry `tx_readingtime.doktypes = 1` as page TSconfig,
        // so doktype-1 pages (1 and 2) pass the activation gate and page 3
        // (doktype 254) does not.
        // The file-backed result cache survives between tests in a run.
        $this->get(CacheManager::class)->getCache('reading_time')->flush();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $this->setUpBackendUser(1);
    }

    /**
     * @param array<string, mixed> $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function dispatch(array $body): array
    {
        $controller = $this->get(RecalculateController::class);
        $request = (new ServerRequest('https://example.com/typo3/ajax/reading-time/recalculate', 'POST'))->withParsedBody($body);
        $response = $controller->recalculateAction($request);
        return [$response->getStatusCode(), json_decode((string)$response->getBody(), true)];
    }

    #[Test]
    public function missingPageIdReturns400(): void
    {
        [$status] = $this->dispatch([]);
        self::assertSame(400, $status);
    }

    #[Test]
    public function inactivePageReturns422(): void
    {
        // Page 3 is doktype 254 (sysfolder) and therefore never active.
        [$status] = $this->dispatch(['pageId' => 3]);
        self::assertSame(422, $status);
    }

    #[Test]
    public function editorWithoutAccessToThePageIsRejected(): void
    {
        // User 2 is no admin and has no page mounts or permissions.
        $this->setUpBackendUser(2);
        [$status, $data] = $this->dispatch(['pageId' => 1, 'languageId' => 0]);

        self::assertSame(403, $status);
        self::assertArrayNotHasKey('minutes', $data);
    }

    #[Test]
    public function editorMayRecalculateAPageTheyMayEditBelowAPageTheyMayOnlySee(): void
    {
        // The usual setup: the editor sees the site root but may only edit
        // the pages below it. Edit access is checked on the page itself, not
        // on every page up the rootline.
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Permissions/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Permissions/be_users.csv');
        $this->setUpBackendUser(3);

        [$status] = $this->dispatch(['pageId' => 21, 'languageId' => 0]);

        self::assertSame(200, $status);
    }

    #[Test]
    public function editorMayNotRecalculateAPageTheyMayOnlySee(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Permissions/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Permissions/be_users.csv');
        $this->setUpBackendUser(3);

        [$status] = $this->dispatch(['pageId' => 22, 'languageId' => 0]);

        self::assertSame(403, $status);
    }

    #[Test]
    public function translatedRowIsResolvedToItsDefaultLanguagePage(): void
    {
        // The value of a translation is cached under the default-language page.
        $this->get(ResultCache::class)->store(1, 1, new ReadingTimeResult(4, 760));

        [$status, $data] = $this->dispatch(['pageId' => 10, 'languageId' => 0]);

        self::assertSame(200, $status);
        self::assertSame(4, $data['suggested']);
        self::assertSame(760, $data['words']);
    }

    #[Test]
    public function manualPageKeepsStoredMinutesAndReturnsFreshSuggestion(): void
    {
        // Page 2 is pinned manually to 7 minutes; the article has grown to 9.
        $this->get(ResultCache::class)->store(2, 0, new ReadingTimeResult(9, 1750));

        [$status, $data] = $this->dispatch(['pageId' => 2, 'languageId' => 0]);

        self::assertSame(200, $status);
        self::assertTrue($data['manual']);
        self::assertSame(7, $data['minutes'], 'Persisted manual value is untouched.');
        self::assertSame(9, $data['suggested'], 'Suggestion reflects the fresh calculation.');
        self::assertSame(1750, $data['words']);
    }

    #[Test]
    public function suggestionComesFromTheCacheForANonManualPage(): void
    {
        $this->get(ResultCache::class)->store(1, 0, new ReadingTimeResult(6, 1100));

        [$status, $data] = $this->dispatch(['pageId' => 1, 'languageId' => 0]);

        self::assertSame(200, $status);
        self::assertFalse($data['manual']);
        self::assertSame(6, $data['suggested']);
        self::assertSame(1100, $data['words']);
    }

    #[Test]
    public function returnsTheTimeOfTheLastChangeFormattedLikeTheForm(): void
    {
        $timestamp = 1796290000;
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->update('pages', ['tx_readingtime_calculated_at' => $timestamp], ['uid' => 1]);

        [, $data] = $this->dispatch(['pageId' => 1, 'languageId' => 0]);

        self::assertSame(BackendUtility::datetime($timestamp), $data['calculatedAt']);
    }

    #[Test]
    public function returnsNoTimeWhenThePageWasNeverCalculated(): void
    {
        [, $data] = $this->dispatch(['pageId' => 1, 'languageId' => 0]);

        self::assertSame('', $data['calculatedAt']);
    }

    #[Test]
    public function fallsBackToPersistedValuesWhenCacheIsEmpty(): void
    {
        // No cache entry stored for page 1: suggestion falls back to the
        // persisted minutes (0 in the fixture).
        [$status, $data] = $this->dispatch(['pageId' => 1, 'languageId' => 0]);

        self::assertSame(200, $status);
        self::assertSame($data['minutes'], $data['suggested']);
        self::assertSame(0, $data['words']);
    }
}
