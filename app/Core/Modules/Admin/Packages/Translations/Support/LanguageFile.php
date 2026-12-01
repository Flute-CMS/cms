<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Support;

use InvalidArgumentException;

/** A language as a table a translator opens in any spreadsheet: key, English, translation. */
final class LanguageFile
{
    public const MAX_BYTES = 16 * 1024 * 1024;

    private const COLUMNS = ['key', 'english', 'translation'];

    private const BOM = "\xEF\xBB\xBF";

    /**
     * Spreadsheets run a cell that starts with one of these, and one that expects semicolons starts a cell after them
     * or after a line break. The quote keeps it text and is dropped on the way back.
     */
    private const FORMULA_START = '((?:^|[;\t\r\n])[ "]*)';

    private const FORMULA_SIGN = '([=+\-@])';

    /** @param array<string, array{source: string, text: string}> $phrases */
    public static function write(array $phrases): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new \RuntimeException('Cannot open a temporary stream');
        }

        fwrite($out, self::BOM);
        fputcsv($out, self::COLUMNS, ',', '"', '');
        foreach ($phrases as $id => $phrase) {
            fputcsv($out, [$id, self::guard($phrase['source']), self::guard($phrase['text'])], ',', '"', '');
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * @return array<string, string> `domain.key` => translation
     * @throws InvalidArgumentException not such a table
     */
    public static function read(string $path): array
    {
        $in = fopen($path, 'r');
        if ($in === false) {
            throw new InvalidArgumentException('unreadable');
        }

        try {
            $first = (string) fgets($in);
            // Spreadsheets in many countries save the table with semicolons, some with tabs.
            $separator = (string) array_search(
                max(
                    $counts = [
                        ',' => substr_count($first, ','),
                        ';' => substr_count($first, ';'),
                        "\t" => substr_count($first, "\t"),
                    ],
                ),
                $counts,
                true,
            );
            $head = array_map(
                static fn(?string $cell): string => strtolower(trim((string) $cell)),
                str_getcsv(str_replace(self::BOM, '', $first), $separator, '"', ''),
            );
            $key = array_search('key', $head, true);
            $text = array_search('translation', $head, true);
            if ($key === false || $text === false) {
                throw new InvalidArgumentException('columns');
            }

            $out = [];
            while (( $row = fgetcsv($in, null, $separator, '"', '') ) !== false) {
                $id = trim((string) ( $row[$key] ?? '' ));
                $value = (string) ( $row[$text] ?? '' );
                if ($id !== '' && mb_check_encoding($value, 'UTF-8')) {
                    $out[$id] = self::unguard($value);
                }
            }

            return $out;
        } finally {
            fclose($in);
        }
    }

    private static function guard(string $text): string
    {
        return (string) preg_replace('/' . self::FORMULA_START . self::FORMULA_SIGN . '/', "$1'$2", $text);
    }

    private static function unguard(string $text): string
    {
        return (string) preg_replace('/' . self::FORMULA_START . "'" . self::FORMULA_SIGN . '/', '$1$2', $text);
    }
}
