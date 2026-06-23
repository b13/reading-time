<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Service;

use B13\ReadingTime\Dto\ReadingTimeResult;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

/**
 * Bridges the frontend render and the backend AJAX recalculation.
 *
 * The frontend listener stores the freshly computed result here; the backend
 * "recalculate" controller reads it back as the suggested value. This is the
 * only way the controller can learn the computed minutes on a manual page,
 * where the persister deliberately does not write them.
 */
final class ResultCache
{
    private const LIFETIME = 300;

    public function __construct(
        private readonly CacheManager $cacheManager,
    ) {
    }

    public function store(int $pageId, int $languageId, ReadingTimeResult $result): void
    {
        $this->cache()->set(
            $this->key($pageId, $languageId),
            ['minutes' => $result->minutes, 'words' => $result->words],
            ['reading_time'],
            self::LIFETIME,
        );
    }

    public function fetch(int $pageId, int $languageId): ?ReadingTimeResult
    {
        $data = $this->cache()->get($this->key($pageId, $languageId));
        if (!is_array($data) || !isset($data['minutes'])) {
            return null;
        }
        return new ReadingTimeResult((int)$data['minutes'], (int)($data['words'] ?? 0));
    }

    private function cache(): FrontendInterface
    {
        return $this->cacheManager->getCache('reading_time');
    }

    private function key(int $pageId, int $languageId): string
    {
        return 'page_' . $pageId . '_lang_' . $languageId;
    }
}
