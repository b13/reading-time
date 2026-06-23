<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Http;

use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Fires a cache-bypassing internal frontend subrequest for a page + language.
 *
 * This funnels every recalculation trigger (content save, backend button)
 * through the single source of truth — the frontend render listener — so the
 * value is computed exactly once and lands in the backend right after saving.
 *
 * The request carries a signed token header the render listener checks before
 * forcing a recalculation, so the endpoint cannot be abused from outside.
 */
final class InternalRequestService
{
    public const TOKEN_HEADER = 'X-Reading-Time-Token';
    private const TOKEN_SCOPE = 'reading_time/internal-request';

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly SiteFinder $siteFinder,
        private readonly HashService $hashService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Triggers a recalculation render for the given page and language.
     * Returns true when the subrequest completed successfully.
     */
    public function triggerRecalculation(int $pageId, int $languageId): bool
    {
        $url = $this->resolveUrl($pageId, $languageId);
        if ($url === null) {
            return false;
        }

        try {
            $response = $this->requestFactory->request($url, 'GET', [
                'headers' => [
                    self::TOKEN_HEADER => $this->createToken($pageId, $languageId),
                    'Cache-Control' => 'no-cache',
                ],
                'allow_redirects' => true,
                'timeout' => 10,
            ]);
            return $response->getStatusCode() >= 200 && $response->getStatusCode() < 400;
        } catch (\Throwable $e) {
            $this->logger->warning('Reading-time subrequest failed for page {page}: {message}', [
                'page' => $pageId,
                'message' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function createToken(int $pageId, int $languageId): string
    {
        return $this->hashService->hmac($pageId . ':' . $languageId, self::TOKEN_SCOPE);
    }

    public function isValidToken(string $token, int $pageId, int $languageId): bool
    {
        return hash_equals($this->createToken($pageId, $languageId), $token);
    }

    private function resolveUrl(int $pageId, int $languageId): ?string
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
            // Throws for an unknown language id; caught below.
            $language = $site->getLanguageById($languageId);
        } catch (\Throwable) {
            return null;
        }

        $uri = $site->getRouter()->generateUri(
            $pageId,
            ['_language' => $language],
        );

        return (string)$uri;
    }
}
