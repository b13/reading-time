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

use B13\ReadingTime\Configuration\ReadingTimeSettings;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Produces the main-content markup the calculation works on.
 *
 * Three extraction modes:
 *   "typoscript" — render lib.readingTimeContent (the main column). Default.
 *   "selector"   — one element of the fully rendered page HTML.
 *   "fields"     — tt_content text fields straight from the database.
 *
 * extract() returns the markup of the main content only, so words and images
 * are both counted from the same source. It returns null when the content
 * could not be determined at all (missing TypoScript object, unsupported or
 * unmatched selector); the caller then keeps the stored value instead of
 * writing 0.
 */
final class ContentExtractor
{
    /**
     * Placeholder in lib.readingTimeContent.select.where that is replaced with
     * the per-site readingTime.colPosList. A where clause without it is used as is.
     */
    public const COLPOS_MARKER = '###READING_TIME_COLPOS###';

    /** header_layout value of a hidden header. */
    private const HIDDEN_HEADER_LAYOUT = '100';

    /** Element name, one class, or one id. */
    private const SELECTOR_PATTERN = '/^(?:[a-zA-Z][a-zA-Z0-9-]*|\.[a-zA-Z_][\w-]*|#[a-zA-Z_][\w-]*)$/';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function extract(
        ServerRequestInterface $request,
        string $renderedHtml,
        int $pageId,
        int $languageId,
        ReadingTimeSettings $settings,
    ): ?string {
        return match ($settings->extractionMode) {
            ReadingTimeSettings::MODE_SELECTOR => $this->extractFromHtml($renderedHtml, $settings->cssSelector),
            ReadingTimeSettings::MODE_FIELDS => $this->extractFromFields($pageId, $languageId, $settings->colPosList),
            default => $this->extractFromTypoScript($request, $settings->colPosList),
        };
    }

    /**
     * @param list<int> $colPosList
     */
    public function extractFromTypoScript(ServerRequestInterface $request, array $colPosList): ?string
    {
        $typoScript = $request->getAttribute('frontend.typoscript');
        $setup = $typoScript?->getSetupArray() ?? [];
        if (!isset($setup['lib.']['readingTimeContent.'])) {
            $this->logger->notice('Reading time: lib.readingTimeContent is not defined; is the b13/reading-time site set active?');
            return null;
        }

        $conf = $this->applyColPosList($setup['lib.']['readingTimeContent.'], $colPosList);

        $contentObjectRenderer = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $contentObjectRenderer->setRequest($request);
        return $contentObjectRenderer->cObjGetSingle($setup['lib.']['readingTimeContent'] ?? 'CONTENT', $conf);
    }

    /**
     * Replaces the colPos placeholder in select.where. A project that set its own
     * where clause (e.g. in a backend-layout condition) keeps it unchanged.
     *
     * @param array<string, mixed> $conf
     * @param list<int> $colPosList
     * @return array<string, mixed>
     */
    public function applyColPosList(array $conf, array $colPosList): array
    {
        $where = $conf['select.']['where'] ?? null;
        if (is_string($where) && str_contains($where, self::COLPOS_MARKER)) {
            $list = implode(',', array_map('intval', $colPosList ?: [0]));
            $conf['select.']['where'] = str_replace(self::COLPOS_MARKER, $list, $where);
        }
        return $conf;
    }

    public function extractFromHtml(string $html, string $selector): ?string
    {
        $selector = trim($selector);
        if (!preg_match(self::SELECTOR_PATTERN, $selector)) {
            $this->logger->warning('Reading time: unsupported CSS selector "{selector}"; use an element name, one class, or one id', [
                'selector' => $selector,
            ]);
            return null;
        }
        if (trim($html) === '') {
            return null;
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // UTF-8 hint so DOMDocument does not mangle multibyte characters.
        $document->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($document);
        $nodes = $xpath->query($this->selectorToXPath($selector));
        $node = $nodes !== false ? $nodes->item(0) : null;
        if ($node === null) {
            return null;
        }

        foreach (iterator_to_array($xpath->query('.//script | .//style', $node) ?: []) as $remove) {
            $remove->parentNode?->removeChild($remove);
        }
        return (string)$document->saveHTML($node);
    }

    /**
     * @param list<int> $colPosList
     */
    public function extractFromFields(int $pageId, int $languageId, array $colPosList): string
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));

        $rows = $queryBuilder
            ->select('header', 'header_layout', 'subheader', 'bodytext')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageId, \Doctrine\DBAL\ParameterType::INTEGER)),
                $queryBuilder->expr()->in('sys_language_uid', $queryBuilder->createNamedParameter([$languageId, -1], Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->in('colPos', $queryBuilder->createNamedParameter($colPosList ?: [0], Connection::PARAM_INT_ARRAY)),
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchAllAssociative();

        $parts = [];
        foreach ($rows as $row) {
            if ((string)($row['header_layout'] ?? '') !== self::HIDDEN_HEADER_LAYOUT) {
                $parts[] = (string)($row['header'] ?? '');
            }
            $parts[] = (string)($row['subheader'] ?? '');
            $parts[] = (string)($row['bodytext'] ?? '');
        }
        // Each part is wrapped so words of adjacent fields never run together.
        return implode('', array_map(
            static fn (string $part): string => '<div>' . $part . '</div>',
            array_filter($parts, static fn (string $part): bool => trim($part) !== '')
        ));
    }

    public function countImages(string $html): int
    {
        return preg_match_all('/<img[\s>\/]/i', $html) ?: 0;
    }

    public function normalize(string $html): string
    {
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        // Keep word boundaries between block elements before stripping tags.
        $html = preg_replace('#<(br|/p|/div|/li|/h[1-6]|/td|/th)\b[^>]*>#i', '$0 ', $html) ?? $html;
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        return trim($text);
    }

    private function selectorToXPath(string $selector): string
    {
        if (str_starts_with($selector, '.')) {
            return "//*[contains(concat(' ', normalize-space(@class), ' '), ' " . substr($selector, 1) . " ')]";
        }
        if (str_starts_with($selector, '#')) {
            return "//*[@id='" . substr($selector, 1) . "']";
        }
        return '//' . $selector;
    }
}
