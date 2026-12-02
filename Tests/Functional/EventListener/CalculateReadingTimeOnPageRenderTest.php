<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Tests\Functional\EventListener;

use B13\ReadingTime\Http\RecalculationToken;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders real frontend requests through the middleware stack and checks who
 * may calculate: only a request with a valid token, and also when the page is
 * already in the page cache.
 */
final class CalculateReadingTimeOnPageRenderTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/reading-time'];

    protected array $configurationToUseInTestInstance = [
        'SYS' => ['encryptionKey' => 'reading-time-functional-test'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Frontend/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Frontend/tt_content.csv');
        $this->writeSiteConfiguration();
        $this->setUpFrontendRootPage(1, ['EXT:reading_time/Tests/Functional/Fixtures/Frontend/setup.typoscript']);
    }

    private function writeSiteConfiguration(): void
    {
        $path = $this->instancePath . '/typo3conf/sites/test';
        if (!is_dir($path)) {
            mkdir($path, 0777, true);
        }
        file_put_contents($path . '/config.yaml', implode("\n", [
            'rootPageId: 1',
            "base: 'https://example.com/'",
            'dependencies:',
            '  - b13/reading-time',
            'languages:',
            '  - languageId: 0',
            '    title: English',
            '    locale: en_US.UTF-8',
            "    base: '/'",
            '',
        ]));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
    }

    private function request(int $pageId, ?string $token = null): void
    {
        $request = (new InternalRequest('https://example.com/'))->withPageId($pageId);
        if ($token !== null) {
            $request = $request->withAddedHeader(RecalculationToken::HEADER, $token);
        }
        $response = $this->executeFrontendSubRequest($request);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
    }

    private function token(int $pageId, int $languageId = 0): string
    {
        return $this->get(RecalculationToken::class)->create($pageId, $languageId, time());
    }

    /**
     * @return array{minutes: int, words: int}
     */
    private function stored(int $pageId): array
    {
        $row = $this->getConnectionPool()->getConnectionForTable('pages')
            ->select(['tx_readingtime_minutes', 'tx_readingtime_words'], 'pages', ['uid' => $pageId])
            ->fetchAssociative();
        return ['minutes' => (int)$row['tx_readingtime_minutes'], 'words' => (int)$row['tx_readingtime_words']];
    }

    #[Test]
    public function aRegularVisitNeverCalculates(): void
    {
        $this->request(1);

        self::assertSame(['minutes' => 0, 'words' => 0], $this->stored(1));
    }

    #[Test]
    public function aForgedTokenNeverCalculates(): void
    {
        $this->request(1, '1.0.' . (time() + 60) . '.' . str_repeat('a', 40));

        self::assertSame(['minutes' => 0, 'words' => 0], $this->stored(1));
    }

    #[Test]
    public function aValidTokenCalculatesTheMainColumnEvenWhenThePageIsCached(): void
    {
        // A plain visit puts the page into the page cache first.
        $this->request(1);
        $this->request(1, $this->token(1));

        // 300 words in colPos 0 at 200 wpm, rounded up. The 50 words of the
        // sidebar in colPos 1 are not counted.
        self::assertSame(['minutes' => 2, 'words' => 300], $this->stored(1));
    }

    #[Test]
    public function aTokenForAnotherPageDoesNotCalculateThisOne(): void
    {
        $this->request(1, $this->token(2));

        self::assertSame(['minutes' => 0, 'words' => 0], $this->stored(1));
    }

    #[Test]
    public function pageTsConfigSelectsTheColumnsPerBackendLayout(): void
    {
        // Page 3 uses a backend layout whose Page TSconfig condition sets the
        // main column to colPos 1: only the 50 words there are counted, not
        // the 300 words in colPos 0.
        $this->request(3, $this->token(3));

        self::assertSame(['minutes' => 1, 'words' => 50], $this->stored(3));
    }

    #[Test]
    public function aManualValueIsKept(): void
    {
        $this->request(2, $this->token(2));

        self::assertSame(['minutes' => 7, 'words' => 300], $this->stored(2));
    }
}
