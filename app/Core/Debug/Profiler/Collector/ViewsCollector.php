<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\Template\TemplateRenderTiming;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Views/Blade panel: per-template render time from TemplateRenderTiming.
 *
 * Count is distinct templates, not render() calls: timing accumulates by view name.
 */
final class ViewsCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        $available = class_exists(TemplateRenderTiming::class);

        $times = $available ? $this->safeTimes() : [];

        $templates = [];
        $total = 0.0;
        foreach ($times as $name => $seconds) {
            $ms = (float) $seconds * 1000;
            $total += $ms;
            $templates[] = ['name' => (string) $name, 'time_ms' => round($ms, 3)];
        }

        usort($templates, static fn($a, $b) => $b['time_ms'] <=> $a['time_ms']);

        $this->setData([
            'available' => $available,
            'templates' => $templates,
            'count' => count($templates),
            'time_ms' => round($total, 3),
        ]);
    }

    public function getName(): string
    {
        return 'views';
    }

    public function getToolbarSegment(): ?string
    {
        $count = $this->getInt('count');
        $ms = $this->getFloat('time_ms');

        return $count > 0 ? sprintf('%d · %.0f ms', $count, $ms) : '0';
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<rect x="4" y="4" width="16" height="4" rx="1"></rect>'
            . '<rect x="4" y="12" width="6" height="8" rx="1"></rect>'
            . '<line x1="14" y1="12" x2="20" y2="12"></line>'
            . '<line x1="14" y1="16" x2="20" y2="16"></line>'
            . '<line x1="14" y1="20" x2="20" y2="20"></line></svg>'
        );
    }

    /** @return array<string,float> view name => seconds; fail-safe */
    private function safeTimes(): array
    {
        try {
            return TemplateRenderTiming::all();
        } catch (\Throwable) {
            return [];
        }
    }
}
