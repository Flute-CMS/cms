<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Pages;

use Cycle\Database\Injection\Fragment;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastAudienceFields;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastRunner;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\NotificationBroadcast;
use Flute\Core\Scheduler\TaskScheduler;

final class BroadcastJournalPage extends Page
{
    public const URL = '/admin/notification-templates/broadcasts';

    public const TABLE = 'broadcasts-table';

    public const TABS = 'broadcasts-tabs';

    private const STATUSES = [
        NotificationBroadcast::SCHEDULED,
        NotificationBroadcast::SENDING,
        NotificationBroadcast::DONE,
        NotificationBroadcast::CANCELLED,
    ];

    public function title(): ?string
    {
        return 'admin-notifications.journal.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.notifications';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), self::TABLE, ['id'], ['status']);
        $status = (string) ( $state->filters()['status'] ?? '' );
        $counts = $this->counts();
        $query = NotificationBroadcast::query()->load('author');
        if (in_array($status, self::STATUSES, true)) {
            $query->where('status', $status);
        }
        $total = ( clone $query )->count();
        $rows = [];
        foreach ($query->orderBy('id', 'DESC')->limit($state->perPage())->offset($state->offset())->fetchAll() as $b) {
            if ($b instanceof NotificationBroadcast) {
                $rows[] = $this->row($b);
            }
        }

        $tabs = [['value' => '', 'label' => 'def.all', 'count' => array_sum($counts)]];
        foreach (self::STATUSES as $key) {
            if (( $counts[$key] ?? 0 ) > 0) {
                $tabs[] = [
                    'value' => $key,
                    'label' => 'admin-notifications.journal.status.' . $key,
                    'count' => $counts[$key],
                ];
            }
        }

        return Schema::make([
            Component::make('page-header', 'broadcasts-header')
                ->props([
                    'title' => 'admin-notifications.journal.title',
                    'description' => 'admin-notifications.journal.description',
                ])
                ->children([
                    Component::make('button', 'broadcasts-new')->props([
                        'label' => 'admin-notifications.journal.new',
                        'href' => NotificationBroadcastPage::url('audience'),
                        'variant' => 'primary',
                        'icon' => 'sl.linear.add-circle',
                    ]),
                ]),
            HubTabs::notifications(),
            ...$this->cronAlert($ctx, $counts),
            Component::make('list-tabs', self::TABS)->props([
                'table' => self::TABLE,
                'filter' => 'status',
                'tabs' => array_sum($counts) > 0 ? $tabs : [],
            ]),
            Table::make(self::TABLE)
                ->columns([
                    Column::make('message', 'admin-notifications.journal.table.message')->view(
                        'admin-emails::journal.message',
                    ),
                    Column::make('audience', 'admin-notifications.journal.table.audience')->width('220px'),
                    Column::make('progress', 'admin-notifications.journal.table.progress')
                        ->width('200px')
                        ->view('admin-emails::journal.progress'),
                    Column::make('when', 'admin-notifications.journal.table.when')
                        ->align('right')
                        ->width('170px')
                        ->view('admin-emails::journal.when'),
                ])
                ->state($state)
                ->rows($rows)
                ->total($total)
                ->emptyText(__(
                    'admin-notifications.journal.' . ( array_sum($counts) > 0 ? 'empty_filtered' : 'empty' ),
                ))
                ->rowActions([
                    RowAction::make('cancelBroadcast', __('admin-notifications.journal.cancel'))
                        ->icon('sl.linear.stop-circle')
                        ->color('danger')
                        ->visibleWhen(static fn(array $row): bool => (bool) $row['open'])
                        ->confirmText(__('admin-notifications.journal.cancel_confirm')),
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('cancelBroadcast')
            ->authorize('admin.notifications')
            ->handler(static function (PageContext $ctx): ActionResult {
                if (!( new BroadcastRunner() )->cancel((int) $ctx->input('id'))) {
                    return ActionResult::make()->toast(__('admin-notifications.journal.not_open'), 'error');
                }

                return ActionResult::make()
                    ->toast(__('admin-notifications.journal.cancelled'), 'success')
                    ->reload(self::TABLE)
                    ->reload(self::TABS);
            }));
    }

    /**
     * @param array<string, int> $counts
     * @return list<Component>
     */
    private function cronAlert(PageContext $ctx, array $counts): array
    {
        $waiting =
            ( $counts[NotificationBroadcast::SCHEDULED] ?? 0 ) + ( $counts[NotificationBroadcast::SENDING] ?? 0 );
        if ($waiting === 0 || config('app.cron_mode') && !app(TaskScheduler::class)->isCronStale()) {
            return [];
        }

        $alert = Component::make('alert', 'broadcasts-cron-off')->props([
            'variant' => 'warning',
            'title' => 'admin-notifications.journal.cron_off',
            'text' => 'admin-notifications.journal.cron_off_text',
        ]);
        if ($ctx->can('admin.boss')) {
            $alert->child(Component::make('button', 'broadcasts-cron-check')->props([
                'label' => 'admin-notifications.journal.cron_check',
                'variant' => 'secondary',
                'href' => (string) url('/admin/diagnostics/scheduler'),
            ]));
        }

        return [$alert];
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $counts = [];
        foreach (db()
            ->select(['status', new Fragment('COUNT(*) AS n')])
            ->from('notification_broadcasts')
            ->groupBy('status')
            ->fetchAll() as $row) {
            $counts[(string) $row['status']] = (int) $row['n'];
        }

        return $counts;
    }

    /** @return array<string, mixed> */
    private function row(NotificationBroadcast $b): array
    {
        return [
            'id' => $b->id,
            'title' => $b->title,
            'content' => $b->content,
            'audience' => BroadcastAudienceFields::label($b->audience),
            'status' => $b->status,
            'open' => $b->isOpen(),
            'total' => $b->total,
            'processed' => $b->processed,
            'reached' => $b->reached,
            'rate' => $b->rate,
            'author' => $b->author?->name,
            'scheduledAt' => $b->scheduledAt,
            'finishedAt' => $b->finishedAt,
        ];
    }
}
