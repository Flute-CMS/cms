<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Scripts;

/**
 * Lint for author JavaScript without a parser: text that never closes, and the calls that replace the loaded document.
 * Not a sandbox: the script is the owner's own code; real parse errors surface on the canvas.
 */
final class SiteScriptLint
{
    private const PAIRS = [')' => '(', ']' => '[', '}' => '{'];

    private const REGEX_AFTER_WORDS = [
        'return',
        'typeof',
        'case',
        'do',
        'else',
        'in',
        'of',
        'void',
        'delete',
        'throw',
        'new',
        'instanceof',
        'yield',
        'await',
    ];

    /** @return list<array{line: int, code: string, what: string, message: string}> errors only; empty = may be saved */
    public static function run(string $script): array
    {
        if (strlen($script) > SiteScript::MAX) {
            return [self::row(
                1,
                'too_large',
                (string) SiteScript::MAX,
                'script is larger than ' . SiteScript::MAX . ' bytes',
            )];
        }

        if (!mb_check_encoding($script, 'UTF-8') || str_contains($script, "\0")) {
            return [self::row(1, 'encoding', '', 'script is not valid UTF-8 text')];
        }

        $rows = [];
        $code = self::scan($script, $rows);

        if (preg_match('/<\/script/i', $script, $m, PREG_OFFSET_CAPTURE) === 1) {
            $rows[] = self::row(
                self::line($script, $m[0][1]),
                'forbidden',
                '</script',
                '"</script" must not appear in the script',
            );
        }

        // Each one throws away the loaded document, on a deferred script always.
        if (preg_match('/\bdocument\s*\.\s*(write|writeln|open)\s*\(/', $code, $m, PREG_OFFSET_CAPTURE) === 1) {
            $what = 'document.' . $m[1][0];
            $rows[] = self::row(
                self::line($script, $m[0][1]),
                'forbidden',
                $what,
                $what . '() replaces the page; change the DOM instead',
            );
        }

        return $rows;
    }

    /**
     * The script with strings, templates, regexes and comments blanked (same offsets); structure errors go to $rows.
     *
     * @param list<array{line: int, code: string, what: string, message: string}> $rows
     */
    private static function scan(string $s, array &$rows): string
    {
        $n = strlen($s);
        $code = $s;
        /** @var list<array{0: string, 1: int}> $stack open bracket (or '`' for a template's `${`) and its offset */
        $stack = [];
        $prev = '';
        $i = 0;

        while ($i < $n) {
            $c = $s[$i];
            $next = $s[$i + 1] ?? '';

            if ($c === '/' && $next === '/') {
                $end = strpos($s, "\n", $i);
                $end = $end === false ? $n : $end;
                $code = self::blank($code, $i, $end);
                $i = $end;

                continue;
            }

            if ($c === '/' && $next === '*') {
                $end = strpos($s, '*/', $i + 2);

                if ($end === false) {
                    $rows[] = self::row(self::line($s, $i), 'unclosed', 'comment', 'comment /* is never closed');

                    return self::blank($code, $i, $n);
                }

                $code = self::blank($code, $i, $end + 2);
                $i = $end + 2;

                continue;
            }

            if ($c === '"' || $c === "'") {
                $end = self::quoted($s, $i, $c);

                if ($end === null) {
                    $rows[] = self::row(self::line($s, $i), 'unclosed', 'string', 'string is never closed');

                    return self::blank($code, $i, $n);
                }

                $code = self::blank($code, $i, $end);
                $i = $end;
                $prev = $c;

                continue;
            }

            if ($c === '`' || $c === '}' && $stack !== [] && $stack[count($stack) - 1][0] === '`') {
                if ($c === '}') {
                    array_pop($stack);
                }

                $at = $i;
                $end = self::template($s, $i + 1);

                if ($end === null) {
                    $rows[] = self::row(
                        self::line($s, $at),
                        'unclosed',
                        'template',
                        'template literal ` is never closed',
                    );

                    return self::blank($code, $at, $n);
                }

                // Stopped at `${`: the expression is scanned as code until its `}` comes back here.
                if ($s[$end - 1] === '{') {
                    $stack[] = ['`', $at];
                }

                $code = self::blank($code, $at, $end);
                $i = $end;
                $prev = $s[$end - 1] === '{' ? '{' : '`';

                continue;
            }

            if ($c === '/' && self::regexAllowed($s, $i, $prev)) {
                $end = self::regex($s, $i);

                // ponytail: a `/` that does not close on its line is read as division; a one-line `a }/ b /` after a block is misread as a regex.
                if ($end !== null) {
                    $code = self::blank($code, $i, $end);
                    $i = $end;
                    $prev = '/';

                    continue;
                }
            }

            if ($c === '(' || $c === '[' || $c === '{') {
                $stack[] = [$c, $i];
            } elseif (isset(self::PAIRS[$c])) {
                $open = array_pop($stack);

                if ($open === null || $open[0] !== self::PAIRS[$c]) {
                    $rows[] = self::row(self::line($s, $i), 'unexpected', $c, 'unexpected "' . $c . '"');

                    return $code;
                }
            }

            if (!ctype_space($c)) {
                $prev = $c;
            }

            $i++;
        }

        if ($stack !== []) {
            [$open, $at] = $stack[count($stack) - 1];
            $what = $open === '`' ? '${' : $open;
            $rows[] = self::row(self::line($s, $at), 'unclosed', $what, '"' . $what . '" is never closed');
        }

        return $code;
    }

    /** Offset after the closing quote; null when the line ends first. */
    private static function quoted(string $s, int $i, string $quote): ?int
    {
        $n = strlen($s);

        for ($j = $i + 1; $j < $n; $j++) {
            if ($s[$j] === '\\') {
                $j++;
            } elseif ($s[$j] === $quote) {
                return $j + 1;
            } elseif ($s[$j] === "\n") {
                return null;
            }
        }

        return null;
    }

    /** Offset after the closing backtick or after a `${`; null when neither comes. */
    private static function template(string $s, int $j): ?int
    {
        $n = strlen($s);

        for (; $j < $n; $j++) {
            if ($s[$j] === '\\') {
                $j++;
            } elseif ($s[$j] === '`') {
                return $j + 1;
            } elseif ($s[$j] === '$' && ( $s[$j + 1] ?? '' ) === '{') {
                return $j + 2;
            }
        }

        return null;
    }

    private static function regexAllowed(string $s, int $i, string $prev): bool
    {
        if ($prev === '' || str_contains('(,=:[!&|?;{}+-*%<>~^', $prev)) {
            return true;
        }

        return (
            preg_match('/([A-Za-z_$][\w$]*)\s*$/', substr($s, max(0, $i - 24), min($i, 24)), $m) === 1
            && in_array($m[1], self::REGEX_AFTER_WORDS, true)
        );
    }

    /** Offset after the regex literal and its flags; null when it does not close on its line. */
    private static function regex(string $s, int $i): ?int
    {
        $n = strlen($s);
        $class = false;

        for ($j = $i + 1; $j < $n; $j++) {
            $c = $s[$j];

            if ($c === "\n") {
                return null;
            }

            if ($c === '\\') {
                $j++;
            } elseif ($c === '[') {
                $class = true;
            } elseif ($c === ']') {
                $class = false;
            } elseif ($c === '/' && !$class) {
                return $j + 1 + strspn($s, 'dgimsuvy', $j + 1);
            }
        }

        return null;
    }

    private static function blank(string $code, int $from, int $to): string
    {
        return substr_replace(
            $code,
            preg_replace('/[^\n]/', ' ', substr($code, $from, $to - $from)) ?? '',
            $from,
            $to - $from,
        );
    }

    private static function line(string $s, int $offset): int
    {
        return substr_count($s, "\n", 0, $offset) + 1;
    }

    /** @return array{line: int, code: string, what: string, message: string} */
    private static function row(int $line, string $code, string $what, string $message): array
    {
        return ['line' => $line, 'code' => $code, 'what' => $what, 'message' => $message];
    }
}
