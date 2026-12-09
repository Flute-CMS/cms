<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Routing;

use Flute\Admin\Packages\Dashboard\Pages\AnalyticsPage;
use Flute\Admin\Packages\Dashboard\Queries\AnalyticsBoard;
use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Admin\UI\Support\ChartSources;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only data for a period-aware chart card, from a registered ChartSources entry (its own permission on top of can:admin).
 */
final class ChartDataController extends BaseController
{
    #[Route(
        uri: '/admin/ui/chart/{source}',
        methods: ['GET'],
        name: 'admin.ui.chart',
        middleware: ['can:admin'],
        where: ['source' => '[a-z0-9._-]{1,64}'],
    )]
    public function show(string $source): Response
    {
        $query = request()->query->all();
        $periods = array_values(array_filter(
            explode(',', (string) ( $query['periods'] ?? '' )),
            static fn(string $p): bool => in_array($p, [...ChartPeriod::PRESETS, 'custom'], true),
        ));
        $period = ChartPeriod::fromInput(
            $query,
            $periods !== [] ? $periods : [...ChartPeriod::PRESETS, 'custom'],
            $periods[0] ?? '7d',
        );

        unset($query['period'], $query['from'], $query['to'], $query['periods']);
        $data = ChartSources::resolve($source, $period, $query);

        if ($data === null) {
            return $this->respondWithError(__('def.unknown_error'), Response::HTTP_NOT_FOUND);
        }

        return $this->json($data);
    }

    /**
     * Lazy sparklines of one screen in one request: `?b=[{"s":"server.players","p":{"server":5},"per":"24h"},…]`.
     * Each entry answers with labels/x/series, or null when unknown or forbidden.
     */
    #[Route(uri: '/admin/ui/sparks', methods: ['GET'], name: 'admin.ui.sparks', middleware: ['can:admin'])]
    public function batch(): Response
    {
        $items = json_decode((string) request()->query->get('b', '[]'), true);
        if (!is_array($items) || count($items) > self::BATCH_MAX) {
            return $this->respondWithError(__('def.unknown_error'), 400);
        }

        $out = [];
        foreach (array_values($items) as $item) {
            $source = is_array($item) ? (string) ( $item['s'] ?? '' ) : '';
            $params = is_array($item) && is_array($item['p'] ?? null) ? $item['p'] : [];
            $key = is_array($item) ? (string) ( $item['per'] ?? '24h' ) : '24h';
            $data = $source !== ''
                ? ChartSources::resolve(
                    $source,
                    ChartPeriod::fromInput(['period' => $key], ChartPeriod::PRESETS, '24h'),
                    $params,
                )
                : null;
            $out[] = $data === null
                ? null
                : array_intersect_key($data, array_flip(['labels', 'x', 'series', 'format', 'suffix', 'gaps']));
        }

        return $this->json(['items' => $out]);
    }

    /**
     * The analytics screen as CSV: one row per bucket of each visible series.
     */
    #[Route(
        uri: '/admin/analytics/export',
        methods: ['GET'],
        name: 'admin.analytics.export',
        middleware: ['can:admin'],
    )]
    public function export(): Response
    {
        $period = ChartPeriod::fromInput(
            request()->query->all(),
            AnalyticsPage::PERIODS,
            AnalyticsPage::DEFAULT_PERIOD,
        );
        $range = $period->toArray();

        $csv = '';
        $header = array_map(
            static fn(string $column): string => (string) __('admin-dashboard.analytics.csv.' . $column),
            ['group', 'chart', 'series', 'bucket', 'value'],
        );
        foreach ([$header, ...AnalyticsBoard::rows($period)] as $row) {
            $csv .=
                implode(',', array_map(static fn(string|int|float $cell): string => is_string($cell)
                    ? '"' . str_replace('"', '""', $cell) . '"'
                    : (string) $cell, $row)) . "\r\n";
        }

        return new Response("\xEF\xBB\xBF" . $csv, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => sprintf(
                'attachment; filename="analytics-%s-%s.csv"',
                $range['from'],
                $range['to'],
            ),
            'Cache-Control' => 'no-store',
        ]);
    }

    private const BATCH_MAX = 100;
}
