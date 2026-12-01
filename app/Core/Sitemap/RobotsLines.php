<?php

declare(strict_types = 1);

namespace Flute\Core\Sitemap;

/** The owner's own robots.txt lines: only the directives a crawler acts on, nothing that could break the file. */
final class RobotsLines
{
    public const MAX_LENGTH = 2000;

    private const DIRECTIVE = '/^(user-agent|allow|disallow|crawl-delay|sitemap)\s*:\s*(.*)$/i';

    /** @return list<string> the valid lines, in order, within the length cap */
    public static function lines(string $text): array
    {
        $lines = [];
        foreach (self::split(mb_substr($text, 0, self::MAX_LENGTH)) as $line) {
            if (self::isValid($line)) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    public static function refusedLine(string $text): ?string
    {
        foreach (self::split($text) as $line) {
            if (!self::isValid($line)) {
                return $line;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function split(string $text): array
    {
        return array_values(array_filter(
            array_map(trim(...), preg_split('/\R/u', $text) ?: []),
            static fn(string $line): bool => $line !== '',
        ));
    }

    private static function isValid(string $line): bool
    {
        if (preg_match(self::DIRECTIVE, $line, $match) !== 1) {
            return false;
        }

        $value = trim($match[2]);

        return match (strtolower($match[1])) {
            'user-agent' => preg_match('/^[^\s:#]+$/', $value) === 1,
            'allow', 'disallow' => $value === '' || preg_match('#^[/*][^\s\#]*$#', $value) === 1,
            'crawl-delay' => preg_match('/^\d{1,4}(\.\d{1,2})?$/', $value) === 1,
            default => preg_match('#^https?://[^\s\#]+$#i', $value) === 1,
        };
    }
}
