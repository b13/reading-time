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

use TYPO3\CMS\Core\Crypto\HashService;

/**
 * Signs and verifies the header that authorises a recalculation request.
 *
 * The token binds page id, language id and an expiry timestamp, signed with an
 * HMAC derived from the installation's encryption key. It is only valid for a
 * short time, so a token that leaks into a proxy or access log cannot be
 * replayed later. The render listener additionally checks that the page and
 * language it renders are the ones the token was issued for.
 */
final class RecalculationToken
{
    public const HEADER = 'X-Reading-Time-Token';
    public const LIFETIME = 120;
    /** Tolerated clock difference between the server that signs and the one that verifies. */
    public const CLOCK_SKEW = 60;
    private const SCOPE = 'reading_time/recalculation-request';

    public function __construct(
        private readonly HashService $hashService,
    ) {
    }

    public function create(int $pageId, int $languageId, int $now): string
    {
        $expires = $now + self::LIFETIME;
        return $pageId . '.' . $languageId . '.' . $expires . '.' . $this->sign($pageId, $languageId, $expires);
    }

    /**
     * Returns the page and language id the token was issued for, or null when the
     * token is malformed, forged, or expired.
     */
    public function verify(string $token, int $now): ?RecalculationRequest
    {
        if (!preg_match('/^(\d{1,10})\.(\d{1,5})\.(\d{1,12})\.([a-f0-9]{40,128})$/', $token, $matches)) {
            return null;
        }
        $pageId = (int)$matches[1];
        $languageId = (int)$matches[2];
        $expires = (int)$matches[3];
        if ($pageId === 0 || $expires < $now - self::CLOCK_SKEW || $expires > $now + self::LIFETIME + self::CLOCK_SKEW) {
            return null;
        }
        if (!hash_equals($this->sign($pageId, $languageId, $expires), $matches[4])) {
            return null;
        }
        return new RecalculationRequest($pageId, $languageId);
    }

    private function sign(int $pageId, int $languageId, int $expires): string
    {
        return $this->hashService->hmac($pageId . ':' . $languageId . ':' . $expires, self::SCOPE);
    }
}
