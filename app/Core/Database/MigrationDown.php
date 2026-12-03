<?php

declare(strict_types = 1);

namespace Flute\Core\Database;

final class MigrationDown
{
    /**
     * @return string|null the code of the file's down() without comments and spaces; null when it declares none
     */
    public static function body(string $file): ?string
    {
        $tokens = token_get_all((string) @file_get_contents($file));
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
                continue;
            }

            $j = $i + 1;
            while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if (!is_array($tokens[$j] ?? null) || strtolower($tokens[$j][1]) !== 'down') {
                continue;
            }

            while ($j < $count && $tokens[$j] !== '{') {
                $j++;
            }

            $depth = 0;
            $code = '';
            for (; $j < $count; $j++) {
                $token = $tokens[$j];
                $text = is_array($token) ? $token[1] : $token;
                if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $depth += match (true) {
                    $text === '}' => -1,
                    $text === '{'
                        || is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)
                        => 1,
                    default => 0,
                };
                if ($depth === 0) {
                    return substr($code, 1);
                }
                $code .= $text;
            }

            return substr($code, 1);
        }

        return null;
    }
}
