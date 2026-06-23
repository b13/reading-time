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

use B13\ReadingTime\Configuration\ExtensionConfiguration;
use B13\ReadingTime\Service\ContentExtractor;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration as CoreExtensionConfiguration;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ContentExtractorTest extends UnitTestCase
{
    private function buildExtractor(): ContentExtractor
    {
        $coreConfig = $this->createMock(CoreExtensionConfiguration::class);
        $coreConfig->method('get')->willReturn(null);

        return new ContentExtractor(
            new ExtensionConfiguration($coreConfig),
            $this->createMock(ConnectionPool::class),
        );
    }

    /**
     * @test
     */
    public function normalizeStripsTagsDecodesEntitiesAndCollapsesWhitespace(): void
    {
        $extractor = $this->buildExtractor();
        $html = "<h1>Hello</h1>\n<p>world &amp;   friends</p>";
        self::assertSame('Hello world & friends', $extractor->normalize($html));
    }

    /**
     * @test
     */
    public function normalizeDropsScriptAndStyleContent(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<style>.a{color:red}</style><p>Visible</p><script>alert(1)</script>';
        self::assertSame('Visible', $extractor->normalize($html));
    }

    /**
     * @test
     */
    public function countImagesCountsImgTags(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<p><img src="a.jpg"> text <img src="b.png"/></p>';
        self::assertSame(2, $extractor->countImages($html));
        self::assertSame(0, $extractor->countImages('<p>no images</p>'));
    }

    /**
     * @test
     */
    public function extractFromHtmlReadsSelectedNodeOnly(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<body><nav>Skip me</nav><main><p>Keep this text</p></main><aside>Sidebar</aside></body>';
        self::assertSame('Keep this text', $extractor->extractFromHtml($html, 'main'));
    }

    /**
     * @test
     */
    public function extractFromHtmlSupportsClassSelector(): void
    {
        $extractor = $this->buildExtractor();
        $html = '<div class="sidebar">Nope</div><div class="main-content">Yes please</div>';
        self::assertSame('Yes please', $extractor->extractFromHtml($html, '.main-content'));
    }
}
