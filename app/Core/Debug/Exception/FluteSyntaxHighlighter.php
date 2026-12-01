<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

/**
 * Lightweight regex highlighter for dev exception pages (no external deps).
 */
final class FluteSyntaxHighlighter
{
    public static function php(string $code): string
    {
        if ($code === '') {
            return '';
        }

        $out = '';
        $len = strlen($code);
        $i = 0;

        $keywords = [
            'abstract',
            'and',
            'array',
            'as',
            'break',
            'callable',
            'case',
            'catch',
            'class',
            'clone',
            'const',
            'continue',
            'declare',
            'default',
            'die',
            'do',
            'echo',
            'else',
            'elseif',
            'empty',
            'enddeclare',
            'endfor',
            'endforeach',
            'endif',
            'endswitch',
            'endwhile',
            'enum',
            'eval',
            'exit',
            'extends',
            'final',
            'finally',
            'fn',
            'for',
            'foreach',
            'function',
            'global',
            'goto',
            'if',
            'implements',
            'include',
            'include_once',
            'instanceof',
            'insteadof',
            'interface',
            'isset',
            'list',
            'match',
            'namespace',
            'new',
            'or',
            'print',
            'private',
            'protected',
            'public',
            'readonly',
            'require',
            'require_once',
            'return',
            'static',
            'switch',
            'throw',
            'trait',
            'try',
            'unset',
            'use',
            'var',
            'while',
            'xor',
            'yield',
            'yield from',
            'true',
            'false',
            'null',
            '__CLASS__',
            '__DIR__',
            '__FILE__',
            '__FUNCTION__',
            '__LINE__',
            '__METHOD__',
            '__NAMESPACE__',
            '__TRAIT__',
        ];
        $keywordPattern = '/\b(' . implode('|', array_map('preg_quote', $keywords)) . ')\b/A';

        while ($i < $len) {
            $rest = substr($code, $i);

            if (str_starts_with($rest, '<?php') || str_starts_with($rest, '<?=') || str_starts_with($rest, '<?')) {
                $tag = str_starts_with($rest, '<?php') ? '<?php' : ( str_starts_with($rest, '<?=') ? '<?=' : '<?' );
                $out .=
                    '<span class="fx-tok-meta">'
                    . htmlspecialchars($tag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($tag);
                continue;
            }

            if ($rest[0] === '/' && isset($rest[1]) && $rest[1] === '/') {
                $end = strpos($rest, "\n");
                $chunk = $end === false ? $rest : substr($rest, 0, $end);
                $out .=
                    '<span class="fx-tok-comment">'
                    . htmlspecialchars($chunk, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($chunk);
                continue;
            }

            if ($rest[0] === '#') {
                $end = strpos($rest, "\n");
                $chunk = $end === false ? $rest : substr($rest, 0, $end);
                $out .=
                    '<span class="fx-tok-comment">'
                    . htmlspecialchars($chunk, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($chunk);
                continue;
            }

            if (preg_match('/^\/\*.*?\*\//s', $rest, $m)) {
                $out .=
                    '<span class="fx-tok-comment">'
                    . htmlspecialchars($m[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($m[0]);
                continue;
            }

            if (preg_match('/^("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')/s', $rest, $m)) {
                $out .=
                    '<span class="fx-tok-string">'
                    . htmlspecialchars($m[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($m[0]);
                continue;
            }

            if (preg_match('/^(-?\d+(?:\.\d+)?)/', $rest, $m)) {
                $out .=
                    '<span class="fx-tok-number">'
                    . htmlspecialchars($m[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($m[0]);
                continue;
            }

            if (preg_match('/^(\$\w+)/', $rest, $m)) {
                $out .=
                    '<span class="fx-tok-var">'
                    . htmlspecialchars($m[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($m[0]);
                continue;
            }

            if (preg_match($keywordPattern, $rest, $m)) {
                $out .=
                    '<span class="fx-tok-keyword">'
                    . htmlspecialchars($m[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($m[0]);
                continue;
            }

            if (preg_match('/^([A-Z][\w\\\\]*)/', $rest, $m)) {
                $out .=
                    '<span class="fx-tok-class">'
                    . htmlspecialchars($m[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($m[0]);
                continue;
            }

            $out .= htmlspecialchars($rest[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $i++;
        }

        return $out;
    }

    public static function json(string $json): string
    {
        if ($json === '') {
            return '';
        }

        $out = '';
        $len = strlen($json);
        $i = 0;

        while ($i < $len) {
            $rest = substr($json, $i);

            if (preg_match('/^("(?:\\\\.|[^"\\\\])*")(\s*:)?/s', $rest, $m)) {
                $class = isset($m[2]) ? 'fx-tok-key' : 'fx-tok-string';
                $out .=
                    '<span class="'
                    . $class
                    . '">'
                    . htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                if (isset($m[2])) {
                    $out .= htmlspecialchars($m[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                }
                $i += strlen($m[0]);
                continue;
            }

            if (preg_match('/^(true|false|null)\b/', $rest, $m)) {
                $out .=
                    '<span class="fx-tok-keyword">'
                    . htmlspecialchars($m[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($m[0]);
                continue;
            }

            if (preg_match('/^(-?\d+(?:\.\d+)?)/', $rest, $m)) {
                $out .=
                    '<span class="fx-tok-number">'
                    . htmlspecialchars($m[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</span>';
                $i += strlen($m[0]);
                continue;
            }

            $out .= htmlspecialchars($rest[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $i++;
        }

        return $out;
    }

    public static function sql(string $sql): string
    {
        if ($sql === '') {
            return '';
        }

        $keywords = [
            'SELECT',
            'FROM',
            'WHERE',
            'JOIN',
            'LEFT',
            'RIGHT',
            'INNER',
            'OUTER',
            'ON',
            'AS',
            'AND',
            'OR',
            'ORDER',
            'BY',
            'GROUP',
            'HAVING',
            'LIMIT',
            'OFFSET',
            'INSERT',
            'INTO',
            'VALUES',
            'UPDATE',
            'SET',
            'DELETE',
            'CREATE',
            'ALTER',
            'DROP',
            'INDEX',
            'TABLE',
            'DISTINCT',
            'UNION',
            'ALL',
            'NULL',
            'IS',
            'NOT',
            'IN',
            'EXISTS',
            'BETWEEN',
            'LIKE',
            'ASC',
            'DESC',
            'COUNT',
            'SUM',
            'AVG',
            'MAX',
            'MIN',
        ];

        $escaped = htmlspecialchars($sql, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return (string) preg_replace_callback(
            '/\b(' . implode('|', $keywords) . ')\b/i',
            static fn(array $m): string => '<span class="fx-tok-keyword">' . $m[0] . '</span>',
            $escaped,
        );
    }
}
