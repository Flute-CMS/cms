<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\Debug\RuntimeMetrics;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memory panel: peak and current memory, memory_limit, GC runs and opcache hit rate.
 */
final class MemoryCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        $m = class_exists(RuntimeMetrics::class) ? RuntimeMetrics::snapshot() : [];

        $this->setData([
            'peak' => (int) ( $m['mem_peak'] ?? memory_get_peak_usage(true) ),
            'current' => (int) ( $m['mem_current'] ?? memory_get_usage(true) ),
            'limit' => (int) ( $m['mem_limit'] ?? -1 ),
            'gc_runs' => (int) ( $m['gc_runs'] ?? 0 ),
            'gc_collected' => (int) ( $m['gc_collected'] ?? 0 ),
            'opcache_hit_rate' => (float) ( $m['opcache_hit_rate'] ?? -1 ),
            'files' => (int) ( $m['files'] ?? count(get_included_files()) ),
            'classes' => (int) ( $m['classes'] ?? count(get_declared_classes()) ),
        ]);
    }

    public function getName(): string
    {
        return 'memory';
    }

    public function getToolbarSegment(): ?string
    {
        return $this->formatBytes($this->getInt('peak'));
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<rect x="5" y="5" width="14" height="14" rx="1"></rect><path d="M9 9h6v6h-6z"></path>'
            . '<path d="M3 10h2"></path><path d="M3 14h2"></path><path d="M10 3v2"></path><path d="M14 3v2"></path>'
            . '<path d="M21 10h-2"></path><path d="M21 14h-2"></path><path d="M14 21v-2"></path><path d="M10 21v-2"></path></svg>'
        );
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $pow = min((int) floor(log($bytes, 1024)), count($units) - 1);

        return sprintf('%.1f %s', $bytes / ( 1024 ** $pow ), $units[$pow]);
    }
}
