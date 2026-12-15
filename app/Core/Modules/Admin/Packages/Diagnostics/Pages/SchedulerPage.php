<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Pages;

use DateTimeImmutable;
use Flute\Admin\Packages\Diagnostics\Handlers\RunTaskAction;
use Flute\Admin\Packages\Diagnostics\Queries\CrashGroupsQuery;
use Flute\Admin\Packages\Diagnostics\Support\CrashTriage;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Filter;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Debug\Exception\FluteExceptionHints;
use Flute\Core\Debug\Exception\FluteExceptionLang;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\SystemHealth\Checks\CronBeatCheck;

/**
 * Read-only list of scheduled tasks with their schedule and last outcome, and a "run now" action.
 */
final class SchedulerPage extends Page
{
    public const TABLE = 'scheduler-table';

    public function title(): ?string
    {
        return 'admin-diagnostics.scheduler.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $tasks = app(TaskScheduler::class);

        $items = [
            Component::make('page-header', 'scheduler-header')->props([
                'title' => 'admin-diagnostics.scheduler.title',
                'description' => 'admin-diagnostics.scheduler.description',
                'icon' => 'sl.linear.stopwatch',
                'docs' => 'maintenance/scheduler',
            ]),
        ];

        if ($tasks->isCronStale()) {
            $beat = $tasks->lastHeartbeat();
            $items[] = Component::make('alert', 'scheduler-cron-stale')->props([
                'variant' => 'warning',
                'title' => $beat === null
                    ? 'admin-diagnostics.scheduler.cron_never'
                    : __('admin-diagnostics.scheduler.cron_stale', ['time' => $beat->format(default_date_format())]),
                'text' => 'admin-diagnostics.scheduler.cron_hint',
            ]);
            $items[] = Component::make('copy-row', 'scheduler-crontab')->props([
                'label' => 'admin-diagnostics.scheduler.crontab',
                'value' => CronBeatCheck::crontab(),
            ]);
        } elseif (
            OnboardingState::hintOpen('scheduler-cron-mode')
            && !config('app.cron_mode')
            && $ctx->can('admin.system')
        ) {
            $items[] = Component::make('hint', 'scheduler-cron-mode')
                ->props([
                    'key' => 'scheduler-cron-mode',
                    'title' => 'admin-diagnostics.scheduler.cron_mode_hint.title',
                    'text' => 'admin-diagnostics.scheduler.cron_mode_hint.text',
                    'icon' => 'sl.linear.stopwatch',
                ])
                ->child(Component::make('button', 'scheduler-cron-mode-enable')->props([
                    'label' => 'admin-diagnostics.scheduler.cron_mode_hint.button',
                    'variant' => 'secondary',
                    'href' => SettingsPlacement::urlOf('platform') . '~cron_mode',
                ]));
        }

        $items[] = $this->table($tasks, TableState::fromQuery($ctx->all(), self::TABLE, [], ['status']));

        return Schema::make($items);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('runTask')->authorize('admin.boss')->handler(RunTaskAction::class),
        );
    }

    private function table(TaskScheduler $tasks, TableState $search): Table
    {
        $now = new DateTimeImmutable();
        // No cron, no next run: a concrete time would promise a start that never comes.
        $stale = $tasks->isCronStale();
        $rows = [];
        // Minutes are as fine as cron gets; seconds only add noise to every row.
        $dateFormat = str_replace(':s', '', default_date_format());
        $lang = new FluteExceptionLang();
        $crashes = new CrashGroupsQuery();

        foreach ($tasks->all() as $name => $task) {
            $state = $tasks->state($name);
            $last = isset($state['last_run_at']) ? new DateTimeImmutable($state['last_run_at']) : null;
            $status = $tasks->isRunning($name) ? 'running' : $state['status'] ?? 'never';
            $error = $status === 'failed' ? trim((string) ( $state['error'] ?? '' )) : '';
            $errorSearch = mb_substr(CrashTriage::readable((string) strtok($error, "\n")), 0, 80);
            $hint = $error === '' ? null : FluteExceptionHints::for($error, $lang);
            $nextRun = $stale ? '—' : $task->nextRunAt($now)->format($dateFormat);

            $rows[] = [
                'id' => $name,
                'title' => (string) __($task->displayLabel()),
                '_name' => (string) __($task->displayLabel()),
                'reason' => $error === '' ? '' : self::reason($error, $hint, $last?->format($dateFormat)),
                'fix' => $hint['text'] ?? '',
                'retry' => $error === '' || $stale
                    ? ''
                    : __('admin-diagnostics.scheduler.retry_at', [':time' => $nextRun]),
                // A failure that never reached the error log (the database itself was down) has nothing to open.
                'errorsUrl' => $error === '' || !$crashes->matches($errorSearch)
                    ? ''
                    : url('/admin/diagnostics/errors', [
                        CrashTriage::TABLE . '_q' => $errorSearch,
                        CrashTriage::TABLE . '_filters' => ['status' => CrashGroupsQuery::STATUS_ALL],
                    ])->get(),
                'schedule' => self::every($task->expression()),
                'lastRun' => $last?->format($dateFormat) ?? '',
                'duration' => isset($state['duration_ms'])
                    ? __('admin-diagnostics.scheduler.ms', [':n' => (string) $state['duration_ms']])
                    : '—',
                'status' => $status,
                'error' => $error,
                'nextRun' => $nextRun,
            ];
        }

        $rows = $search->matching($rows, ['title', 'id']);
        $status = (string) ( $search->filters()['status'] ?? '' );
        if ($status !== '') {
            $rows = array_values(array_filter($rows, static fn(array $row): bool => $row['status'] === $status));
        }
        // Problems first: with a hundred tasks a failed one at the bottom goes unnoticed.
        $rank = static fn(array $row): int => match ($row['status']) {
            'failed' => 0,
            'skipped' => 1,
            'running' => 2,
            default => 3,
        };
        usort($rows, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));

        return Table::make(self::TABLE)
            ->columns([
                Column::make('title', 'admin-diagnostics.scheduler.table.task')
                    ->width('40%')
                    ->view('admin-diagnostics::cells.task-title'),
                Column::make('schedule', 'admin-diagnostics.scheduler.table.schedule')->view(
                    'admin::ui.cells.muted-date',
                ),
                Column::make('lastRun', 'admin-diagnostics.scheduler.table.last_run')->view(
                    'admin::ui.cells.muted-date',
                ),
                Column::make('duration', 'admin-diagnostics.scheduler.table.duration')->align('right'),
                Column::make('status', 'admin-diagnostics.scheduler.table.status')->view(
                    'admin-diagnostics::cells.task-status',
                ),
                Column::make('nextRun', 'admin-diagnostics.scheduler.table.next_run')->view(
                    'admin::ui.cells.muted-date',
                ),
            ])
            ->searchable(['title', 'id'])
            ->filters([
                Filter::choices(
                    'status',
                    __('admin-diagnostics.scheduler.table.status'),
                    array_map(static fn(string $s): string => (string) __('admin-diagnostics.scheduler.status.' . $s), [
                        'failed' => 'failed',
                        'skipped' => 'skipped',
                        'ok' => 'ok',
                        'never' => 'never',
                    ]),
                ),
            ])
            ->prop('searchPlaceholder', 'admin-diagnostics.scheduler.search')
            ->state($search)
            ->rows($rows)
            ->total(count($rows))
            ->footer(false)
            ->rowActions([
                RowAction::make('runTask', __('admin-diagnostics.scheduler.run_now'))->icon('sl.linear.play')->inline(),
            ])
            ->emptyText('admin-diagnostics.scheduler.empty');
    }

    /** When it failed and why: a known cause by its plain title, anything else the task's own message, paths trimmed. */
    /** @param ?array{title: string, text: string, command: ?string} $hint */
    private static function reason(string $error, ?array $hint, ?string $at): string
    {
        $cause = $hint !== null ? $hint['title'] . '.' : mb_strimwidth(CrashTriage::readable($error), 0, 200, '…');

        return $at === null ? $cause : __('admin-diagnostics.scheduler.failed_at', [':time' => $at]) . ' ' . $cause;
    }

    /**
     * Cron in words for common shapes; anything else stays the raw expression, which is still exact.
     */
    private static function every(string $expr): string
    {
        $parts = preg_split('/\s+/', trim($expr)) ?: [];
        if (count($parts) !== 5) {
            return $expr;
        }

        [$min, $hour, $dom, $mon, $dow] = array_map('strval', $parts);
        if ($dom !== '*' || $mon !== '*' || $dow !== '*') {
            return $expr;
        }

        $step = [];
        if ($hour === '*') {
            if ($min === '*') {
                return __('admin-diagnostics.scheduler.every.minute');
            }
            if (preg_match('/^\*\/(\d+)$/', $min, $step) === 1) {
                return (
                    $step[1] === '1'
                        ? __('admin-diagnostics.scheduler.every.minute')
                        : __('admin-diagnostics.scheduler.every.minutes', [':n' => $step[1]])
                );
            }

            return ctype_digit($min) ? __('admin-diagnostics.scheduler.every.hour') : $expr;
        }

        if (ctype_digit($min) && preg_match('/^\*\/(\d+)$/', $hour, $step) === 1) {
            return (
                $step[1] === '1'
                    ? __('admin-diagnostics.scheduler.every.hour')
                    : __('admin-diagnostics.scheduler.every.hours', [':n' => $step[1]])
            );
        }

        return (
            ctype_digit($min) && ctype_digit($hour)
                ? __('admin-diagnostics.scheduler.every.day', [':time' => sprintf(
                    '%02d:%02d',
                    (int) $hour,
                    (int) $min,
                )])
                : $expr
        );
    }
}
