<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler;

/**
 * Code frames and call stacks for the issue view; reads only app/ source (never vendor, config or storage).
 */
final class SourceFrame
{
    private const CONTEXT = 3;

    /**
     * "app/Foo.php:12" → the lines around 12, or null when the file is not app code.
     *
     * @return array{file:string,line:int,start:int,lines:list<string>}|null
     */
    public static function around(string $where): ?array
    {
        if (preg_match('/^(app\/[\w\/.-]+\.php):(\d+)$/', $where, $m) !== 1 || str_contains($m[1], '..')) {
            return null;
        }

        $base = realpath(path('app'));
        $real = realpath(path($m[1]));
        if ($base === false || $real === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }

        $all = @file($real, FILE_IGNORE_NEW_LINES);
        $line = (int) $m[2];
        if ($all === false || $line < 1 || $line > count($all)) {
            return null;
        }

        $start = max(1, $line - self::CONTEXT);
        $lines = array_values(array_slice($all, $start - 1, ( self::CONTEXT * 2 ) + 1));

        return [
            'file' => $m[1],
            'line' => $line,
            'start' => $start,
            'lines' => array_values(array_map(static fn(string $l): string => mb_substr(rtrim($l), 0, 300), $lines)),
        ];
    }

    /**
     * "app/Foo.php:12  Foo::bar()" strings → frames; `app` marks project code.
     *
     * @param array<array-key,mixed> $trace
     * @return list<array{where:string,fn:string,app:bool}>
     */
    public static function stack(array $trace): array
    {
        $out = [];
        foreach ($trace as $frame) {
            if (!is_string($frame)) {
                continue;
            }
            [$where, $fn] = array_pad(preg_split('/\s{2,}/', trim($frame), 2) ?: [], 2, '');
            $app = str_starts_with($where, 'app/') && !str_starts_with($where, 'app/Core/Router/');
            $out[] = ['where' => $where, 'fn' => $fn, 'app' => $app];
        }

        return $out;
    }
}
