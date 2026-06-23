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

use B13\ReadingTime\Configuration\ExtensionConfiguration;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Produces the plain text the calculator works on.
 *
 * Three extraction modes (configurable, see PRD section 6):
 *   A "typoscript" — render lib.readingTimeContent (the main column). Default.
 *   B "selector"   — extract a DOM node from the fully rendered page HTML.
 *   C "fields"     — concatenate tt_content fields straight from the database.
 *
 * Every mode ends in normalize(), so the calculator always receives clean text.
 */
final class ContentExtractor
{
    private const FIELD_LIST = ['header', 'subheader', 'bodytext'];

    public function __construct(
        private readonly ExtensionConfiguration $config,
        private readonly ConnectionPool $connectionPool,
    ) {
    }

    /**
     * Resolves the configured extraction mode and returns normalized plain text.
     *
     * @param list<int> $colPosList Main-content columns for modes A and C.
     */
    public function extract(
        ServerRequestInterface $request,
        string $renderedHtml,
        int $pageId,
        int $languageId,
        array $colPosList,
    ): string {
        return match ($this->config->getExtractionMode()) {
            ExtensionConfiguration::MODE_SELECTOR => $this->extractFromHtml($renderedHtml, $this->config->getCssSelector()),
            ExtensionConfiguration::MODE_FIELDS => $this->extractFromFields($pageId, $languageId, $colPosList),
            default => $this->extractFromTypoScript($request, $colPosList),
        };
    }

    /**
     * Mode A: render lib.readingTimeContent for the given columns.
     *
     * @param list<int> $colPosList
     */
    public function extractFromTypoScript(ServerRequestInterface $request, array $colPosList): string
    {
        $typoScript = $request->getAttribute('frontend.typoscript');
        $setup = $typoScript?->getSetupArray() ?? [];
        if (!isset($setup['lib.']['readingTimeContent.'])) {
            return '';
        }

        $contentObjectRenderer = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $contentObjectRenderer->setRequest($request);

        $conf = $setup['lib.']['readingTimeContent.'];
        // Constrain the CONTENT object to the resolved colPos list, overriding
        // any project default so the per-layout/doktype mapping wins.
        $conf['select.']['where'] = '{#colPos} IN (' . implode(',', $colPosList ?: [0]) . ')';
        $conf['select.']['where.'] = ['insertData' => '0'];

        $html = $contentObjectRenderer->cObjGetSingle($setup['lib.']['readingTimeContent'] ?? 'CONTENT', $conf);

        return $this->normalize($html);
    }

    /**
     * Mode B: extract the text of the first node matching the CSS selector
     * from the fully rendered page HTML.
     */
    public function extractFromHtml(string $html, string $selector): string
    {
        if (trim($html) === '') {
            return '';
        }

        $crawler = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // UTF-8 hint so DOMDocument does not mangle multibyte characters.
        $crawler->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($crawler);
        $query = $this->cssToXPath($selector);
        $nodes = $xpath->query($query);

        if ($nodes === false || $nodes->length === 0) {
            return '';
        }

        // Drop script/style subtrees before reading text content.
        $node = $nodes->item(0);
        foreach ($xpath->query('.//script | .//style', $node) ?: [] as $remove) {
            $remove->parentNode?->removeChild($remove);
        }

        return $this->normalize($node->textContent);
    }

    /**
     * Mode C: concatenate header/subheader/bodytext of the main-column
     * tt_content records directly from the database.
     *
     * @param list<int> $colPosList
     */
    public function extractFromFields(int $pageId, int $languageId, array $colPosList): string
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));

        $rows = $queryBuilder
            ->select(...self::FIELD_LIST)
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageId, \Doctrine\DBAL\ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, \Doctrine\DBAL\ParameterType::INTEGER)),
                $queryBuilder->expr()->in('colPos', $queryBuilder->createNamedParameter($colPosList ?: [0], Connection::PARAM_INT_ARRAY)),
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchAllAssociative();

        $parts = [];
        foreach ($rows as $row) {
            foreach (self::FIELD_LIST as $field) {
                if (!empty($row[$field])) {
                    $parts[] = (string)$row[$field];
                }
            }
        }

        return $this->normalize(implode(' ', $parts));
    }

    /**
     * Counts <img> occurrences in a rendered HTML fragment.
     */
    public function countImages(string $html): int
    {
        return preg_match_all('/<img[\s>]/i', $html) ?: 0;
    }

    /**
     * Reduces a markup fragment to clean, whitespace-normalized plain text:
     * remove script/style, strip tags, decode entities, collapse whitespace.
     */
    public function normalize(string $html): string
    {
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Minimal CSS-selector to XPath translation covering the common cases
     * (element, .class, #id). Keeps the extension dependency-free; projects
     * needing more should use mode A.
     */
    private function cssToXPath(string $selector): string
    {
        $selector = trim($selector);
        if (str_starts_with($selector, '.')) {
            $class = substr($selector, 1);
            return "//*[contains(concat(' ', normalize-space(@class), ' '), ' " . $class . " ')]";
        }
        if (str_starts_with($selector, '#')) {
            return "//*[@id='" . substr($selector, 1) . "']";
        }
        return '//' . ($selector !== '' ? $selector : 'body');
    }
}
