<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Pages;

use DateTimeImmutable;
use Flute\Admin\Packages\Diagnostics\Handlers\RunTaskAction;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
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
            ]),
        ];

        if ($tasks->isCronStale()) {
            $beat = $tasks->lastHeartbeat();
            $items[] = Component::make('alert', 'scheduler-cron-stale')->props([
                'variant' => 'warning',
                'title' => $beat === null
                    ? 'admin-diagnostics.scheduler.cron_never'
                    : __('admin-diagnostics.scheduler.cron_stale', ['time' => $beat->format('d.m.Y H:i')]),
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

        $items[] = $this->table($tasks, TableState::fromQuery($ctx->all(), self::TABLE));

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

        foreach ($tasks->all() as $name => $task) {
            $state = $tasks->state($name);
            $last = isset($state['last_run_at']) ? new DateTimeImmutable($state['last_run_at']) : null;

            $rows[] = [
                'id' => $name,
                'title' => (string) __($task->displayLabel()),
                'desc' => '',
                'schedule' => self::every($task->expression()),
                'lastRun' => $last?->format('d.m.Y H:i:s') ?? '',
                'duration' => isset($state['duration_ms']) ? $state['duration_ms'] . ' ms' : '—',
                'status' => $tasks->isRunning($name) ? 'running' : $state['status'] ?? 'never',
                'error' => $state['error'] ?? null,
                'nextRun' => $stale ? '—' : $task->nextRunAt($now)->format('d.m.Y H:i'),
            ];
        }

        $rows = $search->matching($rows, ['title', 'id']);

        return Table::make(self::TABLE)
            ->columns([
                Column::make('title', 'admin-diagnostics.scheduler.table.task')->view('admin::ui.cells.title-desc'),
                Column::make('schedule', 'admin-diagnostics.scheduler.table.schedule')->width('11rem'),
                Column::make('lastRun', 'admin-diagnostics.scheduler.table.last_run')->view(
                    'admin::ui.cells.muted-date',
                ),
                Column::make('duration', 'admin-diagnostics.scheduler.table.duration')->align('right'),
                Column::make('status', 'admin-diagnostics.scheduler.table.status')->view(
                    'admin-diagnostics::cells.task-status',
                ),
                Column::make('nextRun', 'admin-diagnostics.scheduler.table.next_run'),
            ])
            ->searchable(['title', 'id'])
            ->prop('searchPlaceholder', 'admin-diagnostics.scheduler.search')
            ->state($search)
            ->rows($rows)
            ->total(count($rows))
            ->footer(false)
            ->rowActions([
                RowAction::make('runTask', __('admin-diagnostics.scheduler.run_now'))->icon('sl.linear.play'),
            ])
            ->emptyText('admin-diagnostics.scheduler.empty');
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
                return __('admin-diagnostics.scheduler.every.minutes', [':n' => $step[1]]);
            }

            return ctype_digit($min) ? __('admin-diagnostics.scheduler.every.hour') : $expr;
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
