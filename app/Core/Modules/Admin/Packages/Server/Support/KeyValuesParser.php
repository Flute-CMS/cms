<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

/**
 * Minimal Valve KeyValues reader for plugin configs; duplicate keys keep the LAST value, malformed input never throws.
 */
final class KeyValuesParser
{
    /** Real configs nest a few levels; the cap keeps a hostile file from exhausting the stack. */
    private const MAX_DEPTH = 32;

    /** @return array<string, mixed> */
    public static function parse(string $raw): array
    {
        $tokens = self::tokenize($raw);
        $pos = 0;

        return self::block($tokens, $pos, 0);
    }

    /**
     * @param list<string> $tokens
     * @return array<string, mixed>
     */
    private static function block(array $tokens, int &$pos, int $depth): array
    {
        $out = [];
        $count = count($tokens);

        while ($pos < $count) {
            $token = $tokens[$pos];

            if ($token === '}') {
                $pos++;

                return $out;
            }

            $key = $token;
            $pos++;

            if ($pos >= $count) {
                break;
            }

            if ($tokens[$pos] === '{') {
                $pos++;
                if ($depth >= self::MAX_DEPTH) {
                    $pos = $count;

                    break;
                }
                $out[$key] = self::block($tokens, $pos, $depth + 1);

                continue;
            }

            if ($tokens[$pos] === '}') {
                continue;
            }

            $out[$key] = $tokens[$pos];
            $pos++;
        }

        return $out;
    }

    /** @return list<string> */
    private static function tokenize(string $raw): array
    {
        $tokens = [];
        $len = strlen($raw);
        $i = 0;

        while ($i < $len) {
            $ch = $raw[$i];

            if ($ch === '/' && ( $i + 1 ) < $len && $raw[$i + 1] === '/') {
                while ($i < $len && $raw[$i] !== "\n") {
                    $i++;
                }

                continue;
            }

            if ($ch === '/' && ( $i + 1 ) < $len && $raw[$i + 1] === '*') {
                $end = strpos($raw, '*/', $i + 2);
                $i = $end === false ? $len : $end + 2;

                continue;
            }

            if ($ch === '"') {
                $end = $i + 1;
                $buf = '';
                while ($end < $len && $raw[$end] !== '"') {
                    if ($raw[$end] === '\\' && ( $end + 1 ) < $len) {
                        $buf .= $raw[$end + 1];
                        $end += 2;

                        continue;
                    }
                    $buf .= $raw[$end];
                    $end++;
                }
                $tokens[] = $buf;
                $i = $end + 1;

                continue;
            }

            if ($ch === '{' || $ch === '}') {
                $tokens[] = $ch;
                $i++;

                continue;
            }

            if (ctype_space($ch)) {
                $i++;

                continue;
            }

            $end = $i;
            while ($end < $len && !ctype_space($raw[$end]) && !in_array($raw[$end], ['{', '}', '"'], true)) {
                $end++;
            }
            $tokens[] = substr($raw, $i, $end - $i);
            $i = $end;
        }

        return $tokens;
    }
}
