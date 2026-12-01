<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

/**
 * Blade wraps an error in a ViewException at every view it bubbles through, appending "(View: path)" each time.
 * Folded back, the page leads with the error itself and lists the views it passed.
 */
final class FluteExceptionBlade
{
    private const VIEW_SUFFIX = '~\s*\(View: ([^)]+)\)~';

    /**
     * Strips the view suffixes and drops every link that only repeats its cause: the cause's trace already holds
     * the wrapper's frames, so nothing is lost. A surviving link carries the views, the wrappers and the failed query it absorbed.
     *
     * @param list<array<string, mixed>> $chain
     * @return list<array<string, mixed>>
     */
    public static function fold(array $chain): array
    {
        $folded = [];
        $views = [];
        $wrappers = [];
        $query = null;

        foreach ($chain as $index => $link) {
            preg_match_all(self::VIEW_SUFFIX, (string) $link['message'], $found);
            $views = [...$views, ...$found[1]];
            $link['message'] = self::clean((string) $link['message']);

            $cause = $chain[$index + 1] ?? null;
            if ($cause !== null && $link['message'] === self::clean((string) $cause['message'])) {
                $wrappers[] = (string) $link['short'];
                $query ??= $link['query'] ?? null;

                continue;
            }

            $link['query'] ??= $query;
            $folded[] = $link + ['views' => array_values(array_unique($views)), 'wrapped_by' => $wrappers];
            $views = [];
            $wrappers = [];
            $query = null;
        }

        return $folded;
    }

    /**
     * The Blade source of a compiled view (its footer names it), or null for any other file.
     */
    public static function sourceOf(string $file): ?string
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return null;
        }

        fseek($handle, -512, SEEK_END);
        $tail = (string) fread($handle, 512);
        fclose($handle);

        return preg_match('~/\*\*PATH (.+?) ENDPATH\*\*/~', $tail, $m) === 1 ? $m[1] : null;
    }

    private static function clean(string $message): string
    {
        return trim((string) preg_replace(self::VIEW_SUFFIX, '', $message));
    }
}
