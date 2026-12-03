<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Comments;

use InvalidArgumentException;

/**
 * Pure checks for comment values; commenting needs the Studio edit right.
 */
final class CommentRules
{
    public const MAX_BODY = 2000;

    public const MAX_MENTIONS = 10;

    /** Pin coordinates are per mille of the block box. */
    public const PIN_MAX = 1000;

    private const BLOCK_PATTERN = '/^[A-Za-z0-9_\-]{1,40}$/';

    public const STATUSES = ['open', 'resolved', 'all'];

    /** @throws InvalidArgumentException */
    public static function body(mixed $raw): string
    {
        $body = is_string($raw) ? trim(str_replace("\r\n", "\n", $raw)) : '';

        if ($body === '') {
            throw new InvalidArgumentException('empty');
        }

        if (mb_strlen($body) > self::MAX_BODY) {
            throw new InvalidArgumentException('too_long');
        }

        return $body;
    }

    /** A site path, no query or fragment: `/`, `/rules`. */
    public static function page(mixed $raw): string
    {
        // Control characters are refused before parse_url, which would quietly turn them into `_`.
        $path = is_string($raw) && preg_match('/[\x00-\x1F\x7F]/', $raw) !== 1
            ? (string) parse_url(trim($raw), PHP_URL_PATH)
            : '';

        if ($path === '' || $path[0] !== '/' || mb_strlen($path) > 191) {
            throw new InvalidArgumentException('page');
        }

        return $path;
    }

    public static function block(mixed $raw): string
    {
        if (!is_string($raw) || preg_match(self::BLOCK_PATTERN, $raw) !== 1) {
            throw new InvalidArgumentException('block');
        }

        return $raw;
    }

    public static function pin(mixed $raw): int
    {
        return is_numeric($raw) ? max(0, min(self::PIN_MAX, (int) round((float) $raw))) : 0;
    }

    public static function status(mixed $raw): string
    {
        return is_string($raw) && in_array($raw, self::STATUSES, true) ? $raw : 'open';
    }

    /**
     * Mentions that may be notified: Studio editors other than the author, no repeats, at most MAX_MENTIONS.
     *
     * @param list<int> $allowed ids of the people who can edit Studio
     * @return list<int>
     */
    public static function mentions(mixed $raw, array $allowed, int $author): array
    {
        $ids = is_array($raw) ? $raw : ( is_string($raw) ? json_decode($raw, true) : [] ); // @mago-expect analysis:mixed-assignment — client JSON
        $out = [];

        foreach (is_array($ids) ? $ids : [] as $value) { // @mago-expect analysis:mixed-assignment — client JSON
            $id = is_numeric($value) ? (int) $value : 0;

            if ($id > 0 && $id !== $author && in_array($id, $allowed, true) && !in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return array_slice($out, 0, self::MAX_MENTIONS);
    }

    /** A comment is removed only by the person who wrote it. */
    public static function mayRemove(?int $author, int $user): bool
    {
        return $author !== null && $author > 0 && $author === $user;
    }
}
