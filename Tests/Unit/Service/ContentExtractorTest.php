<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "reading_time" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\ReadingTime\Tests\Unit\Service;

use B13\ReadingTime\Service\ContentExtractor;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ContentExtractorTest extends UnitTestCase
{
    private function buildExtractor(): ContentExtractor
    {
        return new ContentExtractor($this->createMock(ConnectionPool::class), new NullLogger());
    }

    #[Test]
    public function normalizeStripsTagsDecodesEntitiesAndCollapsesWhitespace(): void
    {
        $extractor = $this->buildExtractor();
        $html = "<h1>Hello</h1>\n<p>world &amp;   friends</p>";
        self::assertSame('Hello world & friends', $extractor->normalize($html));
    }

    #[Test]
    public function normalizeDropsScriptAndStyleContent(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<style>.a{color:red}</style><p>Visible</p><script>alert(1)</script>';
        self::assertSame('Visible', $extractor->normalize($html));
    }

    #[Test]
    public function countImagesCountsImgTags(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<p><img src="a.jpg"> text <img src="b.png"/></p>';
        self::assertSame(2, $extractor->countImages($html));
        self::assertSame(0, $extractor->countImages('<p>no images</p>'));
    }

    #[Test]
    public function extractFromHtmlReadsSelectedNodeOnly(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<body><nav>Skip me</nav><main><p>Keep this text</p></main><aside>Sidebar</aside></body>';
        self::assertSame('Keep this text', $extractor->normalize((string)$extractor->extractFromHtml($html, 'main')));
    }

    #[Test]
    public function extractFromHtmlSupportsClassSelector(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<div class="sidebar">Nope</div><div class="main-content">Yes please</div>';
        self::assertSame('Yes please', $extractor->normalize((string)$extractor->extractFromHtml($html, '.main-content')));
    }

    #[Test]
    public function extractFromHtmlSupportsIdSelector(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<div id="nav">Nope</div><div id="content">Counted words</div>';
        self::assertSame('Counted words', $extractor->normalize((string)$extractor->extractFromHtml($html, '#content')));
    }

    #[Test]
    public function extractFromHtmlRejectsUnsupportedSelectors(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<main><article class="text">Body</article></main>';
        self::assertNull($extractor->extractFromHtml($html, 'main article'));
        self::assertNull($extractor->extractFromHtml($html, 'main > article'));
        self::assertNull($extractor->extractFromHtml($html, 'article.text'));
    }

    #[Test]
    public function extractFromHtmlReturnsNullWhenNothingMatches(): void
    {
        $extractor = $this->buildExtractor();
        self::assertNull($extractor->extractFromHtml('<div>Only a div</div>', 'main'));
    }

    #[Test]
    public function extractFromHtmlKeepsImagesOfTheSelectedNodeOnly(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<header><img src="logo.svg"></header><main><p>Text</p><img src="a.jpg"></main><footer><img src="f.png"></footer>';
        self::assertSame(1, $extractor->countImages((string)$extractor->extractFromHtml($html, 'main')));
    }

    #[Test]
    public function normalizeKeepsWordsOfAdjacentBlocksApart(): void
    {
        $extractor = $this->buildExtractor();
        self::assertSame('One Two Three', $extractor->normalize('<p>One</p><p>Two</p><div>Three</div>'));
    }

    #[Test]
    public function applyColPosListReplacesThePlaceholder(): void
    {
        $extractor = $this->buildExtractor();
        $conf = ['select.' => ['where' => '{#colPos} IN (' . ContentExtractor::COLPOS_MARKER . ')']];
        self::assertSame('{#colPos} IN (1,0)', $extractor->applyColPosList($conf, [1, 0])['select.']['where']);
    }

    #[Test]
    public function applyColPosListKeepsAProjectWhereClause(): void
    {
        $extractor = $this->buildExtractor();
        $conf = ['select.' => ['where' => '{#colPos} IN (0,3)']];
        self::assertSame('{#colPos} IN (0,3)', $extractor->applyColPosList($conf, [1])['select.']['where']);
    }
}
