<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Database\DatabaseTimingLogger;
use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Database panel: DatabaseTimingLogger queries with duplicate and N+1 detection.
 * Queries are grouped by normalized shape so repeats reveal likely N+1 loops.
 */
final class DatabaseCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        $queries = class_exists(DatabaseTimingLogger::class) ? DatabaseTimingLogger::getQueries() : [];
        $count = class_exists(DatabaseTimingLogger::class) ? DatabaseTimingLogger::getTotalCount() : 0;
        $time = class_exists(DatabaseTimingLogger::class) ? DatabaseTimingLogger::getTotalTime() : 0.0;

        $shapes = [];
        $rows = [];
        foreach ($queries as $q) {
            $sql = (string) ( $q['query'] ?? '' );
            $shape = $this->normalize($sql);
            $shapes[$shape] = ( $shapes[$shape] ?? 0 ) + 1;
            $rows[] = [
                'sql' => $sql,
                'shape' => $shape,
                'time_ms' => round((float) ( $q['time'] ?? 0 ) * 1000, 3),
                'caller' => (string) ( $q['caller'] ?? '' ),
            ];
        }

        foreach ($rows as &$row) {
            $row['repeat'] = $shapes[$row['shape']] ?? 1;
        }
        unset($row);

        $this->setData([
            'count' => $count,
            'time_ms' => round($time * 1000, 3),
            'queries' => $rows,
            'duplicate_shapes' => count(array_filter($shapes, static fn($n) => $n > 1)),
            'worst_repeat' => $shapes === [] ? 0 : max($shapes),
        ]);
    }

    public function getName(): string
    {
        return 'db';
    }

    public function getToolbarSegment(): ?string
    {
        $count = $this->getInt('count');
        $ms = $this->getFloat('time_ms');

        return $count > 0 ? sprintf('%d · %.0f ms', $count, $ms) : '0';
    }

    /** Warn (yellow) when N+1 is likely — consumed by the toolbar status class. */
    public function getStatus(): string
    {
        return $this->getInt('worst_repeat') >= 3 ? 'warning' : 'normal';
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<ellipse cx="12" cy="6" rx="8" ry="3"></ellipse>'
            . '<path d="M4 6v6a8 3 0 0 0 16 0v-6"></path><path d="M4 12v6a8 3 0 0 0 16 0v-6"></path></svg>'
        );
    }

    /** Collapse literals so "id = 1" and "id = 2" share a shape for N+1 grouping. */
    private function normalize(string $sql): string
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql)) ?? $sql;
        $sql = preg_replace("/'[^']*'/", '?', $sql) ?? $sql;
        $sql = preg_replace('/\b\d+\b/', '?', $sql) ?? $sql;

        return mb_strtolower($sql);
    }
}
