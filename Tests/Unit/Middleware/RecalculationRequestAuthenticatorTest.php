<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Tests\Unit\Middleware;

use B13\ReadingTime\Http\RecalculationRequest;
use B13\ReadingTime\Http\RecalculationToken;
use B13\ReadingTime\Middleware\RecalculationRequestAuthenticator;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class RecalculationRequestAuthenticatorTest extends UnitTestCase
{
    private const NOW = 1_800_000_000;

    private ?ServerRequestInterface $handledRequest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'reading-time-test-key';
    }

    private function process(ServerRequestInterface $request): void
    {
        $context = new Context();
        $context->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . self::NOW)));
        $middleware = new RecalculationRequestAuthenticator(new RecalculationToken(new HashService()), $context);

        $handler = new class($this) implements RequestHandlerInterface {
            public function __construct(private readonly RecalculationRequestAuthenticatorTest $test)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->test->capture($request);
                return new Response();
            }
        };
        $middleware->process($request, $handler);
    }

    public function capture(ServerRequestInterface $request): void
    {
        $this->handledRequest = $request;
    }

    private function cachingAllowed(): bool
    {
        $instruction = $this->handledRequest?->getAttribute('frontend.cache.instruction');
        return !$instruction instanceof CacheInstruction || $instruction->isCachingAllowed();
    }

    #[Test]
    public function aRegularRequestKeepsThePageCache(): void
    {
        $this->process(new ServerRequest('https://example.com/'));

        self::assertTrue($this->cachingAllowed());
        self::assertNull($this->handledRequest?->getAttribute(RecalculationRequest::ATTRIBUTE));
    }

    #[Test]
    public function aValidTokenDisablesThePageCacheAndMarksTheRequest(): void
    {
        $token = (new RecalculationToken(new HashService()))->create(5, 0, self::NOW);
        $this->process((new ServerRequest('https://example.com/'))->withHeader(RecalculationToken::HEADER, $token));

        self::assertFalse($this->cachingAllowed());
        $recalculation = $this->handledRequest?->getAttribute(RecalculationRequest::ATTRIBUTE);
        self::assertInstanceOf(RecalculationRequest::class, $recalculation);
        self::assertTrue($recalculation->matches(5, 0));
    }

    #[Test]
    public function aForgedTokenIsIgnored(): void
    {
        $this->process(
            (new ServerRequest('https://example.com/'))
                ->withHeader(RecalculationToken::HEADER, '5.0.' . (self::NOW + 60) . '.' . str_repeat('a', 40))
        );

        self::assertTrue($this->cachingAllowed());
        self::assertNull($this->handledRequest?->getAttribute(RecalculationRequest::ATTRIBUTE));
    }
}
