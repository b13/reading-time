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
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Sends the recalculation request for a page and language to the frontend.
 *
 * Every recalculation trigger (content save, backend button) goes through the
 * frontend render listener, so the value is computed in exactly one place and
 * from the content as the frontend really renders it. The request carries a
 * signed, short-lived token; the RecalculationRequestAuthenticator middleware
 * disables the page cache for it and the render listener only calculates for
 * such a request.
 */
final class InternalRequestService
{
    private const CONNECT_TIMEOUT = 3;
    private const TIMEOUT = 10;

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly SiteFinder $siteFinder,
        private readonly RecalculationToken $token,
        private readonly Context $context,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Triggers a recalculation render for the given page and language.
     * Returns true when the frontend answered the request successfully.
     */
    public function triggerRecalculation(int $pageId, int $languageId): bool
    {
        $url = $this->resolveUrl($pageId, $languageId);
        if ($url === null) {
            return false;
        }

        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp', time());

        try {
            $response = $this->requestFactory->request($url, 'GET', [
                'headers' => [
                    RecalculationToken::HEADER => $this->token->create($pageId, $languageId, $now),
                ],
                // Follows e.g. an http → https or trailing-slash redirect of the site.
                'allow_redirects' => ['max' => 3, 'protocols' => ['http', 'https']],
                'connect_timeout' => self::CONNECT_TIMEOUT,
                'timeout' => self::TIMEOUT,
                'http_errors' => false,
            ]);
            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return true;
            }
            $this->logger->warning('Reading-time recalculation request for page {page} answered with HTTP {status}', [
                'page' => $pageId,
                'status' => $status,
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('Reading-time recalculation request for page {page} failed: {message}', [
                'page' => $pageId,
                'message' => $e->getMessage(),
            ]);
        }
        return false;
    }

    /**
     * Returns the ids of all languages of the site the page belongs to.
     *
     * @return list<int>
     */
    public function getLanguageIds(int $pageId): array
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
        } catch (\Throwable) {
            return [];
        }
        return array_values(array_map(
            static fn ($language): int => $language->getLanguageId(),
            $site->getLanguages()
        ));
    }

    private function resolveUrl(int $pageId, int $languageId): ?string
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
            // Throws for an unknown language id; caught below.
            $language = $site->getLanguageById($languageId);
            $uri = $site->getRouter()->generateUri($pageId, ['_language' => $language]);
        } catch (\Throwable) {
            return null;
        }

        // A site base without a host ("/") yields a relative URL, which cannot be
        // requested from the server. Give up early instead of failing slowly.
        if ($uri->getScheme() === '' || $uri->getHost() === '') {
            $this->logger->notice('Reading-time recalculation skipped for page {page}: the site base has no absolute URL', [
                'page' => $pageId,
            ]);
            return null;
        }

        return (string)$uri;
    }
}
