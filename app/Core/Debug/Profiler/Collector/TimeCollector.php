<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\App;
use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\ModulesManager\ModuleRegister;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Time/Timeline panel — request lifecycle waterfall + boot times.
 *
 * Contiguous lifecycle segments from the FLUTE_* markers, plus service and module boot times, with start offsets for the timeline.
 */
final class TimeCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        // A worker define()d the FLUTE_* markers at boot: only the per-request start is current.
        $workerStart = isset($_SERVER['FLUTE_REQUEST_START']) ? (float) $_SERVER['FLUTE_REQUEST_START'] : null;
        $start = $workerStart ?? ( defined('FLUTE_START') ? (float) constant('FLUTE_START') : microtime(true) );
        $total = ( microtime(true) - $start ) * 1000;

        /** @var array<string,float> $phases */
        $phases = $workerStart === null ? self::phasesFor($total) : ['Request' => max(0.0, $total)];

        $rows = [];
        $cursor = 0.0;
        foreach ($phases as $label => $ms) {
            $ms = round((float) $ms, 3);
            $rows[] = ['label' => (string) $label, 'start' => round($cursor, 3), 'duration' => $ms];
            $cursor += $ms;
        }

        $this->setData([
            'total' => round($total, 2),
            'phases' => array_map(static fn($v) => round((float) $v, 3), $phases),
            'events' => $rows,
            'providers' => $this->msMap($this->safeBootTimes()),
            'modules' => $this->msMap(ModuleRegister::getModulesBootTimes()),
        ]);
    }

    public function getName(): string
    {
        return 'time';
    }

    public function getToolbarSegment(): ?string
    {
        return sprintf('%.0f ms', $this->getFloat('total'));
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<circle cx="7" cy="7" r="4"></circle><path d="M7 3v4h4"></path>'
            . '<line x1="9" y1="17" x2="9" y2="21"></line><line x1="17" y1="14" x2="17" y2="21"></line>'
            . '<line x1="13" y1="13" x2="13" y2="21"></line><line x1="21" y1="12" x2="21" y2="21"></line></svg>'
        );
    }

    /** @return array<string,float> seconds keyed by class-string */
    private function safeBootTimes(): array
    {
        try {
            $app = App::getInstance();

            return $app->getBootTimes();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Contiguous, non-overlapping lifecycle segments that tile the whole request: each runs to the next marker, so they sum to the total.
     *
     * @return array<string,float> milliseconds keyed by phase label
     */
    private static function phasesFor(float $totalMs): array
    {
        $now = microtime(true);

        // Ordered [label => marker-constant]; labels are unique by construction.
        $markers = [
            'Bootstrap' => 'FLUTE_START',
            'Container' => 'FLUTE_CONTAINER_START',
            'Boot' => 'FLUTE_CONTAINER_END',
            'Dispatch' => 'FLUTE_ROUTER_START',
            'Response' => 'FLUTE_DISPATCH_END',
            'Finalize' => 'FLUTE_ROUTER_END',
            'Send' => 'FLUTE_DEFERRED_SAVE_END',
        ];

        // Keep only defined markers, preserving order, as [label => timestamp].
        $points = [];
        foreach ($markers as $label => $const) {
            if (!defined($const)) {
                continue;
            }
            $ts = constant($const);
            if (is_numeric($ts)) {
                $points[$label] = (float) $ts;
            }
        }

        $phases = [];
        $previous = null;
        foreach ([...$points, '' => $now] as $label => $ts) {
            if ($previous !== null && $ts > $previous[1]) {
                $phases[$previous[0]] = ( $ts - $previous[1] ) * 1000;
            }
            $previous = [$label, $ts];
        }

        if ($phases === []) {
            $phases['Request'] = max(0.0, $totalMs);
        }

        return $phases;
    }

    /**
     * @param array<string,float> $times seconds
     * @return array<string,float> ms, shortened labels, only non-trivial entries
     */
    private function msMap(array $times): array
    {
        $out = [];
        foreach ($times as $label => $seconds) {
            $ms = (float) $seconds * 1000;
            if ($ms <= 0.01) {
                continue;
            }
            $short = str_contains((string) $label, '\\')
                ? substr(strrchr((string) $label, '\\') ?: (string) $label, 1)
                : (string) $label;
            $out[$short] = round($ms, 3);
        }
        arsort($out);

        return $out;
    }
}
