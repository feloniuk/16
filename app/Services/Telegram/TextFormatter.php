<?php

namespace App\Services\Telegram;

class TextFormatter
{
    /**
     * Escape user-supplied text for a Telegram message sent with parse_mode HTML.
     */
    public static function escape(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Collapse the text into a single line and cut it to the given number of characters.
     */
    public static function truncate(?string $text, int $length): string
    {
        $singleLine = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        if (mb_strlen($singleLine) <= $length) {
            return $singleLine;
        }

        return rtrim(mb_substr($singleLine, 0, max(1, $length - 1))).'…';
    }

    /**
     * Escape the text and split it into chunks that each stay within the given size,
     * never cutting through an HTML entity.
     *
     * @return list<string>
     */
    public static function splitEscaped(?string $text, int $limit): array
    {
        $chunks = [];
        $current = '';
        $currentSize = 0;

        foreach (mb_str_split((string) $text) as $character) {
            $escaped = self::escape($character);
            $size = $escaped !== $character
                ? strlen($escaped)
                : (mb_ord($character) > 0xFFFF ? 2 : 1);

            if ($currentSize + $size > $limit && $current !== '') {
                $chunks[] = $current;
                $current = '';
                $currentSize = 0;
            }

            $current .= $escaped;
            $currentSize += $size;
        }

        if ($current !== '' || $chunks === []) {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
