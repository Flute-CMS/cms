<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Tables;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Flute\Admin\Packages\Logs\Support\JournalPresenter;
use Flute\Admin\Packages\Payment\Support\InvoiceStatus;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\HistoryEvent;

/**
 * Fixed embedded tables of the player page: latest rows only, so no toolbar and no pagination footer.
 */
final class PlayerCardTables
{
    private const RECENT = 10;

    public static function payments(User $user): Table
    {
        $invoices = PaymentInvoice::query()
            ->where('user_id', $user->id)
            ->orderBy('id', 'DESC')
            ->limit(self::RECENT)
            ->fetchAll();
        $reversals = InvoiceStatus::reversals($invoices);
        $rows = [];
        foreach ($invoices as $invoice) {
            $status = InvoiceStatus::of($invoice, $reversals);
            $rows[] = [
                'id' => $invoice->id,
                'when' => self::moment($invoice->paidAt ?? $invoice->createdAt),
                'amount' =>
                    number_format($invoice->currency ? $invoice->originalAmount : $invoice->amount, 2, '.', ' ')
                        . ' '
                        . ( $invoice->currency->code ?? (string) config('lk.currency_view', '') ),
                'gateway' => $invoice->gateway ?: '—',
                'state' => ['tone' => InvoiceStatus::tone($status), 'label' => InvoiceStatus::label($status)],
            ];
        }

        return self::embedded('player-payments-table', $rows)
            ->columns([
                Column::make('when', 'admin-players.card.when')->width('24%'),
                Column::make('amount', 'admin-players.card.amount'),
                Column::make('gateway', 'admin-players.card.gateway'),
                Column::make('state', 'admin-players.status')->view('admin::ui.cells.player-tone')->align('right'),
            ])
            ->emptyText('admin-players.card.no_payments')
            ->prop('emptyIcon', 'sl.linear.card');
    }

    public static function ledger(User $user): Table
    {
        $currency = (string) config('lk.currency_view', '');
        $rows = [];
        foreach (BalanceHistory::query()
            ->where('user_id', $user->id)
            ->orderBy('id', 'DESC')
            ->limit(self::RECENT)
            ->fetchAll() as $entry) {
            $typeKey = 'profile.edit.balance_history.types.' . $entry->type;
            $type = __($typeKey) !== $typeKey ? __($typeKey) : $entry->type;
            $rows[] = [
                'id' => $entry->id,
                'when' => self::moment($entry->createdAt),
                'change' => [
                    'tone' => $entry->amount >= 0 ? 'success' : 'danger',
                    'label' =>
                        ( $entry->amount >= 0 ? '+' : '' )
                            . number_format($entry->amount, 2, '.', ' ')
                            . ' '
                            . $currency,
                ],
                'what' => $entry->description ? $type . ' · ' . $entry->description : $type,
                'after' => number_format($entry->balanceAfter, 2, '.', ' ') . ' ' . $currency,
            ];
        }

        return self::embedded('player-ledger-table', $rows)
            ->columns([
                Column::make('when', 'admin-players.card.when')->width('24%'),
                Column::make('change', 'admin-players.card.change')->view('admin::ui.cells.player-tone'),
                Column::make('what', 'admin-players.card.details'),
                Column::make('after', 'admin-players.card.balance_after')->align('right'),
            ])
            ->emptyText('admin-players.card.no_ledger')
            ->prop('emptyIcon', 'sl.linear.wallet');
    }

    /** Site bans, newest first, with whether each is still in force. */
    public static function bans(User $user): Table
    {
        $now = new DateTimeImmutable();
        $rows = [];
        $blocks = UserBlock::query()->where('user_id', $user->id)->load('blockedBy')->orderBy('id', 'DESC')->fetchAll();
        foreach ($blocks as $block) {
            $active = $block->isActive && ( $block->blockedUntil === null || $block->blockedUntil > $now );
            $rows[] = [
                'id' => $block->id,
                'reason' => $block->reason,
                'by' => $block->blockedBy->name ?? '—',
                'from' => self::moment($block->blockedFrom),
                'until' => $block->blockedUntil !== null
                    ? self::moment($block->blockedUntil)
                    : __('admin-users.status.forever'),
                'state' => $active
                    ? ['tone' => 'danger', 'label' => __('admin-players.card.ban_active')]
                    : ['tone' => 'muted', 'label' => __('admin-players.card.ban_over')],
            ];
        }

        return self::embedded('player-bans-table', $rows)
            ->columns([
                Column::make('reason', 'admin-players.modal.reason'),
                Column::make('by', 'admin-players.card.merged_by')->width('16%'),
                Column::make('from', 'admin-players.card.ban_from')->width('17%'),
                Column::make('until', 'admin-players.card.ban_until')->width('17%'),
                Column::make('state', 'admin-players.status')->view('admin::ui.cells.player-tone')->align('right'),
            ])
            ->emptyText('admin-players.card.no_bans')
            ->prop('emptyHint', 'admin-players.card.no_bans_hint')
            ->prop('emptyIcon', 'sl.linear.shield-check');
    }

    /**
     * Money has its own tab (payments, wallet): the activity keeps sign-ins, roles, bans, consents.
     * ponytail: one wide page cut in PHP; a per-kind filter in the provider if it ever falls short.
     *
     * @param array{events: list<HistoryEvent>, hasMore: bool} $timeline
     * @return array{events: list<HistoryEvent>, hasMore: bool}
     */
    public static function withoutMoney(array $timeline, int $limit, ?User $user = null): array
    {
        $shown = array_values(array_filter(
            $timeline['events'],
            static fn(HistoryEvent $event): bool => (
                !str_starts_with($event->id, 'account.balance:') && !str_starts_with($event->id, 'account.invoice:')
            ),
        ));
        if ($user !== null) {
            $shown = array_merge($shown, self::journal($user, $limit + 1));
            usort($shown, static fn(HistoryEvent $a, HistoryEvent $b): int => $b->occurredAt <=> $a->occurredAt);
        }

        return [
            'events' => array_slice($shown, 0, $limit),
            'hasMore' => $timeline['hasMore'] || count($shown) > $limit,
        ];
    }

    /**
     * Journal entries for this account, minus password re-checks (noise here).
     *
     * @return list<HistoryEvent>
     */
    private static function journal(User $user, int $limit): array
    {
        try {
            $logs = AuditLog::query()
                ->load('actor')
                ->where('entity', 'user')
                ->where('entityId', (string) $user->id)
                ->where('action', 'not in', new Parameter(['auth.step_up', 'wallet.transfer']))
                ->orderBy('createdAt', 'DESC')
                ->limit($limit)
                ->fetchAll();
        } catch (\Throwable $e) {
            logs()->warning($e);

            return [];
        }

        // The same step by the same person in a row says nothing new: it is folded into the newest one.
        /** @var list<AuditLog> $heads */
        $heads = [];
        $counts = [];
        $last = null;
        foreach ($logs as $log) {
            $run = $log->action . '|' . ( $log->actor->id ?? 0 );
            if ($run === $last) {
                $counts[count($counts) - 1]++;

                continue;
            }
            $last = $run;
            $heads[] = $log;
            $counts[] = 1;
        }

        $events = [];
        foreach ($heads as $i => $log) {
            $count = $counts[$i];
            $event = JournalPresenter::event($log->action);
            $actor = $log->actor->name ?? __('admin-audit.labels.system');
            // The journal names the verb only; here the object is always this account.
            $key = 'admin-players.journal.' . str_replace('.', '_', $log->action);
            $title = __($key) !== $key ? __($key) : trim($event['label'] . ' ' . $event['detail']);
            $events[] = new HistoryEvent(
                id: 'journal:' . $log->id,
                source: 'journal',
                title: $count > 1 ? __('admin-players.card.repeated', ['title' => $title, 'count' => $count]) : $title,
                occurredAt: $log->createdAt,
                description: $actor === $user->name ? '' : $actor,
                icon: $event['icon'],
                tone: $event['tone'] === 'danger' ? Badge::TONE_DANGER : Badge::TONE_NEUTRAL,
            );
        }

        return $events;
    }

    /**
     * @param array{events: list<HistoryEvent>, hasMore: bool} $timeline
     */
    public static function timeline(array $timeline): Table
    {
        $tz = new DateTimeZone((string) config('app.timezone', 'UTC'));

        $rows = [];
        foreach ($timeline['events'] as $event) {
            $rows[] = [
                'id' => $event->id,
                'when' => $event->occurredAt->setTimezone($tz)->format('d.m.Y H:i'),
                'title' => $event->title,
                'icon' => $event->icon,
                'tone' => $event->tone,
                'description' => $event->description,
            ];
        }

        return self::embedded('player-timeline-table', $rows)
            ->columns([
                Column::make('title', 'admin-players.card.event')->view('admin::ui.cells.player-event'),
                Column::make('when', 'admin-players.card.when')->width('160px')->align('right'),
            ])
            ->emptyText('admin-players.timeline_empty')
            ->prop('emptyHint', 'admin-players.timeline_empty_text');
    }

    /**
     * @param list<array{id: int, name: string, steam: string}> $candidates
     */
    public static function mergeCandidates(array $candidates): Table
    {
        return self::embedded('player-merge-candidates', $candidates)
            ->columns([
                Column::make('name', 'admin-players.card.candidate'),
                Column::make('steam', 'admin-players.identity.steam'),
            ])
            ->rowActions([
                RowAction::make('mergePlayer', 'admin-players.merge.do')
                    ->icon('sl.linear.branching-paths-up')
                    ->confirmText(__('admin-players.merge.confirm')),
            ])
            ->emptyText('admin-players.card.no_candidates')
            ->prop('emptyIcon', 'sl.linear.users-group-rounded');
    }

    /**
     * @param list<array{id: int, loserName: string, at: DateTimeInterface|string, actor: ?string}> $merges
     */
    public static function mergeHistory(array $merges): Table
    {
        return self::embedded('player-merge-history', $merges)
            ->columns([
                Column::make('loserName', 'admin-players.card.merged_player'),
                Column::make('at', 'admin-players.card.merged_at')->width('20%'),
                Column::make('actor', 'admin-players.card.merged_by')->width('22%'),
            ])
            ->rowActions([
                RowAction::make('unmergePlayer', 'admin-players.merge.unmerge')
                    ->icon('sl.linear.branching-paths-down')
                    ->confirmText(__('admin-players.merge.unmerge_confirm')),
            ])
            ->emptyText('admin-players.card.no_merges');
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private static function embedded(string $id, array $rows): Table
    {
        return Table::make($id)->rows($rows)->total(count($rows))->footer(false);
    }

    public static function moment(?DateTimeInterface $date, string $format = 'd.m.Y H:i'): string
    {
        if ($date === null) {
            return '—';
        }

        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone((string) config('app.timezone', 'UTC')))
            ->format($format);
    }
}
