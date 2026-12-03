<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Tests\Functional\Hooks;

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Checks which saves send a recalculation request, and for which page and
 * language. The requests are captured by a Guzzle handler instead of being
 * sent.
 */
final class DataHandlerHookTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/reading-time'];

    protected array $configurationToUseInTestInstance = [
        'SYS' => ['encryptionKey' => 'reading-time-functional-test'],
    ];

    /**
     * @var list<string>
     */
    private static array $requested = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Hooks/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->writeSiteConfiguration();

        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        self::$requested = [];
        $GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler']['reading-time-capture'] = static fn (callable $handler): callable
            => static function (RequestInterface $request): \GuzzleHttp\Promise\PromiseInterface {
                self::$requested[] = (string)$request->getUri();
                return Create::promiseFor(new Response(200));
            };
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler']['reading-time-capture']);
        parent::tearDown();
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
            '  - languageId: 1',
            '    title: Deutsch',
            '    locale: de_DE.UTF-8',
            "    base: '/de/'",
            '',
        ]));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function save(array $data): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
    }

    #[Test]
    public function savingContentRecalculatesItsPage(): void
    {
        $this->save(['tt_content' => [1 => ['bodytext' => 'one two three four']]]);

        self::assertSame(['https://example.com/article'], self::$requested);
    }

    #[Test]
    public function changingTheBackendLayoutRecalculatesThePageInEveryLanguage(): void
    {
        $this->save(['pages' => [2 => ['backend_layout' => 'pagets__landing']]]);

        sort(self::$requested);
        self::assertSame(['https://example.com/article', 'https://example.com/de/article'], self::$requested);
    }

    #[Test]
    public function changingOtherPagePropertiesDoesNotRecalculate(): void
    {
        $this->save(['pages' => [2 => ['title' => 'Renamed']]]);

        self::assertSame([], self::$requested);
    }

    #[Test]
    public function savingTheSameBackendLayoutAgainDoesNotRecalculate(): void
    {
        $this->save(['pages' => [4 => ['backend_layout' => '', 'title' => 'Other page']]]);

        self::assertSame([], self::$requested);
    }
}
