<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion;

use Flute\Core\Discussion\Emoji\EmojiCatalog;
use Flute\Core\Discussion\Emoji\EmojiImages;

/**
 * What the admin set for reactions per type of object (Settings → Comments and reactions): rows of
 * `discussion.reactions.types` = `type`, `enabled`, `keys` (emoji and sticker keys, one string), `exclusive`.
 */
final class ReactionRules
{
    public function enabled(string $type): bool
    {
        return (bool) ( $this->row($type)['enabled'] ?? true );
    }

    /** @return ?list<string> the admin's own keys for the type, null = the type keeps its set */
    public function keys(string $type): ?array
    {
        $keys = self::parseKeys((string) ( $this->row($type)['keys'] ?? '' ));

        return $keys === [] ? null : $keys;
    }

    public function exclusive(string $type): bool
    {
        $row = $this->row($type);
        if (isset($row['exclusive'])) {
            return (bool) $row['exclusive'];
        }

        // a type is a dotted name, so it cannot be a config path segment
        return (bool) ( ( (array) config('discussion.reactions.exclusive', []) )[$type] ?? false );
    }

    /**
     * Keys from what the admin typed: emoji as they are, `like`-style keys and `sticker_12`, split by spaces or commas.
     *
     * @return list<string>
     */
    public static function parseKeys(string $typed): array
    {
        $keys = [];
        foreach (preg_split('/[\s,]+/u', trim($typed)) ?: [] as $word) {
            if ($word === '') {
                continue;
            }
            if (preg_match('/\A[a-z0-9_]{1,32}\z/', $word) === 1) {
                $keys[] = $word;

                continue;
            }
            preg_match_all(EmojiImages::SEQUENCE, $word, $m);
            // A keyboard often types ❤ without its variation selector, which the sequence does not take.
            $found = $m[0] !== [] ? $m[0] : array_filter([EmojiCatalog::canonical($word)]);
            foreach ($found as $emoji) {
                $key = Reactions::emojiKey(EmojiCatalog::canonical($emoji) ?? $emoji);
                if ($key !== null) {
                    $keys[] = $key;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * The same keys as the admin types them back: emoji as glyphs, other keys as they are.
     *
     * @param list<string> $keys
     */
    public static function formatKeys(array $keys): string
    {
        return implode(' ', array_map(
            static fn(string $key): string => Reactions::emojiOf($key) ?? $key,
            array_filter($keys, static fn(mixed $key): bool => is_string($key)),
        ));
    }

    /** @return array<string, mixed> */
    private function row(string $type): array
    {
        foreach ((array) config('discussion.reactions.types', []) as $row) {
            if (is_array($row) && ( $row['type'] ?? null ) === $type) {
                return $row;
            }
        }

        return [];
    }
}
