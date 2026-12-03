<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Emoji;

/**
 * The emoji every shipped image set draws, in picker order; names come per locale, English when a locale has none.
 */
final class EmojiCatalog
{
    public const GROUPS = [
        'smileys',
        'people',
        'nature',
        'food',
        'activities',
        'travel',
        'objects',
        'symbols',
        'flags',
    ];

    /** @var ?list<array{e: string, k: string, g: string}> */
    private static ?array $all = null;

    /** @var ?array<string, string> file key => emoji */
    private static ?array $index = null;

    /** @var array<string, array<string, string>> */
    private static array $names = [];

    /** @return list<array{e: string, k: string, g: string}> */
    public static function all(): array
    {
        return self::$all ??= require __DIR__ . '/catalog.php';
    }

    /** `1f602`, `2764` (no U+FE0F), `1f3f3-200d-1f308`: the name of an emoji's file in every set. */
    public static function fileKey(string $emoji): string
    {
        $points = [];
        foreach (mb_str_split($emoji) as $char) {
            $code = mb_ord($char);
            if ($code !== false && $code !== 0xFE0F) {
                $points[] = dechex($code);
            }
        }

        return implode('-', $points);
    }

    public static function has(string $emoji): bool
    {
        return isset(self::index()[self::fileKey($emoji)]);
    }

    /** @return ?string the catalogue's form of the emoji (fully qualified), null when no set draws it */
    public static function canonical(string $emoji): ?string
    {
        return self::index()[self::fileKey($emoji)] ?? null;
    }

    /** @return array<string, string> file key => "label|tag tag", the locale's or else English */
    public static function names(string $locale): array
    {
        $locale = preg_match('/\A[a-z]{2}\z/', $locale) === 1 ? $locale : 'en';
        if (!isset(self::$names[$locale])) {
            $file = __DIR__ . '/names/' . $locale . '.php';
            self::$names[$locale] = match (true) {
                is_file($file) => require $file,
                $locale === 'en' => [],
                default => self::names('en'),
            };
        }

        return self::$names[$locale];
    }

    /** @return array<string, string> */
    private static function index(): array
    {
        if (self::$index === null) {
            self::$index = [];
            foreach (self::all() as $row) {
                self::$index[$row['k']] = $row['e'];
            }
        }

        return self::$index;
    }
}
