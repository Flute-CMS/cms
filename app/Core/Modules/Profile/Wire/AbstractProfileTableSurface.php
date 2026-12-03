<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Wire;

use Carbon\Carbon;
use DateTimeInterface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Wire\Contracts\WireSurface;

/**
 * Read-only paginated profile finance tables (balance history + payments).
 * Only registered `setPage` action; identity from session, never request body.
 */
abstract class AbstractProfileTableSurface implements WireSurface
{
    protected int $perPage = 10;

    /**
     * Authenticated-only: the table reads the CURRENT user's rows. An anonymous
     * request can never address another user's data because the user id is taken
     * from the session, not the request.
     */
    public function authorize(PageContext $context): bool
    {
        return function_exists('user') && user()->isLoggedIn();
    }

    public function actions(PageContext $context): ActionRegistry
    {
        // The page must ride along: the fragment reload is a separate GET, so
        // without it the table re-renders page 1 and the pager looks dead.
        return ( new ActionRegistry() )->register(ActionDescriptor::make('setPage')
            ->readOnly()
            ->handler(fn(PageContext $ctx): ActionResult => ActionResult::make()->reload($this->fragmentId(), ['page' => max(
                1,
                (int) $ctx->input('page', 1),
            )])));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        if ($fragmentId !== $this->fragmentId()) {
            return null;
        }

        return (string) template()->render($this->view(), $this->viewData($context));
    }

    /**
     * Fragment id, mirroring the surface id: the one fragment is the table body and pager.
     */
    public function fragmentId(): string
    {
        return $this->id();
    }

    /**
     * Resolves the page from request input, clamped to [1, totalPages].
     *
     * @return array{int, int, int} {page, totalPages, total}
     */
    protected function resolvePage(PageContext $context, int $total): array
    {
        $totalPages = max(1, (int) ceil($total / $this->perPage));
        $page = (int) $context->input('page', 1);
        $page = min(max(1, $page), $totalPages);

        return [$page, $totalPages, $total];
    }

    /**
     * Groups rows by date: today, yesterday, this week, then month-year buckets with locale-aware labels.
     *
     * @template T of object{createdAt: DateTimeInterface}
     * @param iterable<T> $rows
     * @param callable(T, Carbon): array $rowData
     * @return array<int, array{label: string, rows: array<int, array>}>
     */
    protected function groupByDate(iterable $rows, callable $rowData): array
    {
        $now = Carbon::now();
        $startOfWeek = $now->copy()->startOfWeek();
        $lang = strtolower((string) app()->getLang());

        $buckets = [];
        $order = [];

        foreach ($rows as $row) {
            $date = Carbon::instance($row->createdAt);

            if ($date->isSameDay($now)) {
                $key = 'today';
                $label = __('profile.edit.balance_history.groups.today');
            } elseif ($date->isSameDay($now->copy()->subDay())) {
                $key = 'yesterday';
                $label = __('profile.edit.balance_history.groups.yesterday');
            } elseif ($date->greaterThanOrEqualTo($startOfWeek)) {
                $key = 'week';
                $label = __('profile.edit.balance_history.groups.week');
            } else {
                $key = $date->format('Y-m');
                $label = ucfirst($date->settings(['locale' => $lang])->translatedFormat('F Y'));
            }

            if (!isset($buckets[$key])) {
                $buckets[$key] = ['label' => $label, 'rows' => []];
                $order[] = $key;
            }

            $buckets[$key]['rows'][] = $rowData($row, $date);
        }

        $result = [];
        foreach ($order as $key) {
            $result[] = $buckets[$key];
        }

        return $result;
    }

    /**
     * Blade template rendered for both the initial server paint and every wire
     * fragment swap.
     */
    abstract protected function view(): string;

    /**
     * Build the full view payload (groups + pagination meta) for the current
     * request/page. Shared by the host page's initial render and the fragment
     * endpoint so the two are byte-identical.
     *
     * @return array<string, mixed>
     */
    abstract public function viewData(PageContext $context): array;
}
