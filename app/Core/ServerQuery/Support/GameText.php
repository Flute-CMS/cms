<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Support;

final class GameText
{
    /**
     * Valid UTF-8 stays; anything else is read as the legacy code page the server most likely used.
     * Cyrillic hosts send Windows-1251, everyone else Windows-1252; a run of 0xC0–0xFF bytes means Cyrillic.
     */
    public static function utf8(string $text): string
    {
        if ($text === '' || mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        $high = preg_match_all('/[\xC0-\xFF]/', $text);
        $letters = preg_match_all('/[A-Za-z\xC0-\xFF]/', $text);
        $from = $high > 0 && ( $high * 2 ) >= $letters ? 'Windows-1251' : 'Windows-1252';

        return (string) mb_convert_encoding($text, 'UTF-8', $from);
    }

    public static function strip(string $text): string
    {
        $text = (string) preg_replace('/\^[0-9]|§[0-9a-fk-orx]/iu', '', self::utf8($text));

        return trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text));
    }

    /**
     * @return list<string>
     */
    public static function tags(string $list): array
    {
        return array_values(array_filter(
            array_map(trim(...), explode(',', $list)),
            static fn(string $t): bool => $t !== '',
        ));
    }
}
