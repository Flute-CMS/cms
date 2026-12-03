<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Package;

use InvalidArgumentException;
use stdClass;

/**
 * The manifest JSON both sides of the release contract hash: keys sorted by bytes at every depth,
 * lists in order, no whitespace, `/` and non-ASCII unescaped, no fractions, no control characters.
 */
final class CanonicalJson
{
    /**
     * Pass a tree from `json_decode($json, false)`: an empty PHP array is a list, so an empty map
     * must come as `stdClass` to stay `{}`.
     *
     * @throws InvalidArgumentException
     */
    public static function encode(mixed $tree): string
    {
        return json_encode(self::sorted($tree), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function sorted(mixed $node): mixed
    {
        if (is_float($node)) {
            throw new InvalidArgumentException('The manifest holds a fractional number.');
        }

        if (is_string($node) && preg_match('/[\x00-\x1F\x7F]/', $node)) {
            throw new InvalidArgumentException('The manifest holds a control character.');
        }

        if (is_array($node) && array_is_list($node)) {
            return array_map(self::sorted(...), $node);
        }

        if (!is_array($node) && !$node instanceof stdClass) {
            return $node;
        }

        $fields = is_array($node) ? $node : get_object_vars($node);
        ksort($fields, SORT_STRING);
        $sorted = new stdClass();
        foreach ($fields as $key => $value) {
            self::sorted((string) $key);
            $sorted->{(string) $key} = self::sorted($value);
        }

        return $sorted;
    }
}
