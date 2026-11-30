<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Middleware;

use B13\ReadingTime\Http\RecalculationRequest;
use B13\ReadingTime\Http\RecalculationToken;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

/**
 * Recognises the recalculation request the backend sends to the frontend.
 *
 * A request with a valid, unexpired token header is rendered with the page
 * cache disabled, so the content is really generated, and is marked with a
 * request attribute the render listener requires before it calculates. Any
 * other request, including one with a forged or expired token, passes through
 * untouched: visitors can neither bypass the page cache nor trigger writes.
 */
final class RecalculationRequestAuthenticator implements MiddlewareInterface
{
    public function __construct(
        private readonly RecalculationToken $token,
        private readonly Context $context,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $header = $request->getHeaderLine(RecalculationToken::HEADER);
        if ($header === '') {
            return $handler->handle($request);
        }

        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp', time());
        $recalculation = $this->token->verify($header, $now);
        if ($recalculation === null) {
            return $handler->handle($request);
        }

        $cacheInstruction = $request->getAttribute('frontend.cache.instruction', new CacheInstruction());
        $cacheInstruction->disableCache('EXT:reading_time: Recalculation request disabled the page cache.');

        return $handler->handle(
            $request
                ->withAttribute('frontend.cache.instruction', $cacheInstruction)
                ->withAttribute(RecalculationRequest::ATTRIBUTE, $recalculation)
        );
    }
}
