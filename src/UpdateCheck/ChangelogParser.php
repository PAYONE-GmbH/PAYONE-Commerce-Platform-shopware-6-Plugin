<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\UpdateCheck;

/**
 * Turns a changelog file (changelog/<language>/<version>.md) into plain lines for the administration.
 *
 * The administration renders the lines as text, never as HTML, so a manipulated changelog cannot inject markup.
 */
final class ChangelogParser
{
    private const MAX_LINES = 100;

    private const MAX_LENGTH = 500;

    /**
     * @return list<array{type: 'heading'|'item'|'text', text: string}>
     */
    public static function parse(string $markdown, string $version): array
    {
        $lines = [];

        foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
            $text = trim($line);

            if ('' === $text) {
                continue;
            }
            $count = \count($lines);

            if (preg_match('/^#+\s*(.*)$/', $text, $match)) {
                // The file starts with its own version as title, which the administration shows anyway.
                if (0 === $count && trim($match[1]) === $version) {
                    continue;
                }
                $lines[] = [ 'type' => 'heading', 'text' => self::clean($match[1]) ];
            } elseif (preg_match('/^[-*+]\s+(.*)$/', $text, $match)) {
                $lines[] = [ 'type' => 'item', 'text' => self::clean($match[1]) ];
            } elseif (0 < $count && 'item' === $lines[$count - 1]['type'] && preg_match('/^\s/', $line)) {
                // An indented line continues the item above it.
                $lines[$count - 1] = [ 'type' => 'item', 'text' => self::clean($lines[$count - 1]['text'] . ' ' . $text) ];
            } else {
                $lines[] = [ 'type' => 'text', 'text' => self::clean($text) ];
            }

            if (\count($lines) >= self::MAX_LINES) {
                break;
            }
        }
        $result = [];

        foreach ($lines as $line) {
            if ('' !== $line['text']) {
                $result[] = $line;
            }
        }

        return $result;
    }

    private static function clean(string $text): string
    {
        // Markdown emphasis and code marks only clutter plain text.
        $text = trim(str_replace([ '**', '__', '`' ], '', $text));

        return mb_substr($text, 0, self::MAX_LENGTH);
    }
}
