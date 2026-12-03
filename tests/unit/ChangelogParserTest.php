<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\UpdateCheck\ChangelogParser;
use PHPUnit\Framework\TestCase;

class ChangelogParserTest extends TestCase
{
    public function testParsesHeadingsItemsAndText(): void
    {
        $markdown = <<<'MD'
            # 7.1.0

            Short summary.

            ### **Bugfixes**
            - [#86cavp9v0] Fixed `something`
              that continues here
            * Second item

            MD;

        self::assertSame([
            [ 'type' => 'text', 'text' => 'Short summary.' ],
            [ 'type' => 'heading', 'text' => 'Bugfixes' ],
            [ 'type' => 'item', 'text' => '[#86cavp9v0] Fixed something that continues here' ],
            [ 'type' => 'item', 'text' => 'Second item' ],
        ], ChangelogParser::parse($markdown, '7.1.0'));
    }

    public function testKeepsAFirstHeadingThatIsNotTheVersion(): void
    {
        self::assertSame(
            [ [ 'type' => 'heading', 'text' => 'Features' ], [ 'type' => 'item', 'text' => 'New' ] ],
            ChangelogParser::parse("# Features\n- New", '7.1.0'),
        );
    }

    public function testKeepsMarkupAsPlainText(): void
    {
        // The administration renders text only; the parser must not drop or interpret markup.
        $lines = ChangelogParser::parse('- <img src=x onerror=alert(1)>', '7.1.0');

        self::assertSame('<img src=x onerror=alert(1)>', $lines[0]['text']);
    }

    public function testLimitsLinesAndLength(): void
    {
        $lines = ChangelogParser::parse(str_repeat('- ' . str_repeat('x', 600) . "\n", 150), '7.1.0');

        self::assertCount(100, $lines);
        self::assertSame(500, mb_strlen($lines[0]['text']));
    }

    public function testEmptyFileGivesNoLines(): void
    {
        self::assertSame([], ChangelogParser::parse("# 7.1.0\n\n", '7.1.0'));
    }
}
