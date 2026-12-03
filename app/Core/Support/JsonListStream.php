<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use UnexpectedValueException;

/**
 * Each element is cut out by bracket depth and decoded alone: the files are too large to decode whole on a small host.
 */
final class JsonListStream
{
    /**
     * @return \Generator<int, list<array<string, mixed>>>
     * @throws UnexpectedValueException the file is not a complete JSON list of objects
     */
    public static function chunks(string $path, int $size = 500): \Generator
    {
        $broken = static fn(): UnexpectedValueException => new UnexpectedValueException(
            'Not a complete JSON list of objects: ' . basename($path),
        );
        $handle = fopen($path, 'rb') ?: throw $broken();
        try {
            $started = $closed = $inString = $escaped = false;
            $depth = 0;
            $element = '';
            $chunk = [];
            while (!$closed && ( $part = fread($handle, 65536) ) !== false && $part !== '') {
                $length = strlen($part);
                $from = 0;
                for ($i = 0; $i < $length; $i++) {
                    $c = $part[$i];
                    if (!$started) {
                        if ($c === '[') {
                            $started = true;
                            $from = $i + 1;
                        } elseif (!ctype_space($c)) {
                            throw $broken();
                        }
                        continue;
                    }
                    if ($inString) {
                        if ($escaped) {
                            $escaped = false;
                        } elseif ($c === '\\') {
                            $escaped = true;
                        } elseif ($c === '"') {
                            $inString = false;
                        }
                        continue;
                    }
                    if ($c === '"') {
                        $inString = true;
                    } elseif ($c === '{' || $c === '[') {
                        if ($depth === 0) {
                            $from = $i;
                            $element = '';
                        }
                        $depth++;
                    } elseif ($c === '}' || $c === ']' && $depth > 0) {
                        $depth--;
                        if ($depth === 0) {
                            $row = json_decode($element . substr($part, $from, $i + 1 - $from), true);
                            if (!is_array($row) || array_is_list($row) && $row !== []) {
                                throw $broken();
                            }
                            $chunk[] = $row;
                            $element = '';
                            $from = $i + 1;
                            if (count($chunk) >= $size) {
                                yield $chunk;
                                $chunk = [];
                            }
                        }
                    } elseif ($c === ']') {
                        $closed = true;
                        break;
                    }
                }
                if ($started && !$closed && $depth > 0) {
                    $element .= substr($part, $from);
                }
            }
            if (!$closed || $depth !== 0) {
                throw $broken();
            }
            if ($chunk !== []) {
                yield $chunk;
            }
        } finally {
            fclose($handle);
        }
    }
}
