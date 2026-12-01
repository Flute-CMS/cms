<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Stack;

/**
 * Self/inclusive roll-up of raw xhprof edges ("parent==>child" => ['ct' => n, 'wt' => us]).
 * The root "main()" record (not an edge) carries the wall time of the whole profiled window.
 * Pure: no I/O, safe to run on stored data.
 */
final class StackSummary
{
    /**
     * @param array<string,array<string,int>> $edges
     * @return array{wall:int,calls:int,functions:int}
     */
    public static function totals(array $edges): array
    {
        $calls = 0;
        $names = [];

        foreach ($edges as $key => $info) {
            if (!str_contains($key, '==>')) {
                $names[$key] = true;
                continue;
            }

            [$parent, $child] = explode('==>', $key, 2);
            $calls += (int) ( $info['ct'] ?? 0 );
            $names[$parent] = true;
            $names[$child] = true;
        }

        $wall = (int) ( $edges['main()']['wt'] ?? 0 );
        if ($wall === 0) {
            foreach ($edges as $info) {
                $wall = max($wall, (int) ( $info['wt'] ?? 0 ));
            }
        }

        return ['wall' => $wall, 'calls' => $calls, 'functions' => count($names)];
    }

    /**
     * Per-function calls, self and inclusive wall time, microseconds.
     *
     * @param array<string,array<string,int>> $edges
     * @return array<string,array{calls:int,self:int,inclusive:int}>
     */
    public static function functions(array $edges): array
    {
        $calls = [];
        $self = [];
        $inclusive = [];
        $names = [];

        foreach ($edges as $key => $info) {
            if (!str_contains($key, '==>')) {
                continue;
            }

            [$parent, $child] = explode('==>', $key, 2);
            $wt = (int) ( $info['wt'] ?? 0 );

            $names[$parent] = true;
            $names[$child] = true;
            $inclusive[$child] = ( $inclusive[$child] ?? 0 ) + $wt;
            $calls[$child] = ( $calls[$child] ?? 0 ) + (int) ( $info['ct'] ?? 0 );
            // The child's inclusive time is not the parent's own: subtract it while accumulating.
            $self[$parent] = ( $self[$parent] ?? 0 ) - $wt;
        }

        $wall = (int) ( $edges['main()']['wt'] ?? 0 );
        if ($wall > 0) {
            $names['main()'] = true;
            $inclusive['main()'] = ( $inclusive['main()'] ?? 0 ) + $wall;
        }

        $out = [];
        foreach (array_keys($names) as $fn) {
            $inclusiveUs = (int) ( $inclusive[$fn] ?? 0 );
            $out[$fn] = [
                'calls' => (int) ( $calls[$fn] ?? 0 ),
                'self' => (int) ( $self[$fn] ?? 0 ) + $inclusiveUs,
                'inclusive' => $inclusiveUs,
            ];
        }

        return $out;
    }

    /**
     * Sorted top list, `self` or `inclusive`, newest first by the metric.
     *
     * @param array<string,array<string,int>> $edges
     * @return list<array{function:string,calls:int,self:int,inclusive:int,self_pct:float,inclusive_pct:float}>
     */
    public static function top(array $edges, string $metric = 'self', int $limit = 20): array
    {
        $wall = self::totals($edges)['wall'] ?: 1;
        $rows = [];

        foreach (self::functions($edges) as $fn => $row) {
            if ($row['self'] <= 0 && $metric === 'self') {
                continue;
            }

            $rows[] = [
                'function' => $fn,
                'calls' => $row['calls'],
                'self' => $row['self'],
                'inclusive' => $row['inclusive'],
                'self_pct' => round(( $row['self'] * 100 ) / $wall, 1),
                'inclusive_pct' => round(( $row['inclusive'] * 100 ) / $wall, 1),
            ];
        }

        usort($rows, static fn($a, $b) => $b[$metric] <=> $a[$metric]);

        return array_slice($rows, 0, max(1, $limit));
    }

    /**
     * Self wall time by code bucket: engine, admin panel, closures, compiled/eval code, one per
     * vendor package, global functions, main.
     *
     * @param array<string,array<string,int>> $edges
     * @return array<string,array{self:int,self_pct:float,calls:int}>
     */
    public static function rollup(array $edges): array
    {
        $wall = self::totals($edges)['wall'] ?: 1;
        $buckets = [];

        foreach (self::functions($edges) as $fn => $row) {
            $bucket = self::bucket($fn);
            $buckets[$bucket] ??= ['self' => 0, 'self_pct' => 0.0, 'calls' => 0];
            $buckets[$bucket]['self'] += $row['self'];
            $buckets[$bucket]['calls'] += $row['calls'];
        }

        foreach ($buckets as $bucket => $row) {
            $buckets[$bucket]['self_pct'] = round(( $row['self'] * 100 ) / $wall, 1);
        }

        uasort($buckets, static fn($a, $b) => $b['self'] <=> $a['self']);

        return $buckets;
    }

    private static function bucket(string $fn): string
    {
        if ($fn === 'main()') {
            return 'main';
        }

        if (str_contains($fn, '{closure}') || str_starts_with($fn, 'closure$')) {
            return 'closures';
        }

        if (str_contains($fn, "eval()'d code")) {
            return 'compiled/eval';
        }

        if (!str_contains($fn, '\\')) {
            return 'global functions';
        }

        if (str_starts_with($fn, 'Flute\\Admin\\')) {
            return 'admin panel';
        }

        if (str_starts_with($fn, 'Flute\\')) {
            return 'engine (app)';
        }

        $vendor = explode('\\', $fn, 2)[0];

        return 'vendor/' . $vendor;
    }

    /**
     * Compact display name: last two namespace segments plus the method.
     */
    public static function shorten(string $fn): string
    {
        if ($fn === 'main()') {
            return $fn;
        }

        $method = '';
        $at = strpos($fn, '::');
        if ($at !== false) {
            $method = substr($fn, $at + 2);
            $fn = substr($fn, 0, $at);
        }

        if (!str_contains($fn, '\\')) {
            return $fn . ( $method !== '' ? '::' . $method : '' );
        }

        $parts = explode('\\', $fn);
        $keep = count($parts) > 2 ? array_slice($parts, -2) : $parts;

        return implode('\\', $keep) . ( $method !== '' ? '::' . $method : '' );
    }
}
