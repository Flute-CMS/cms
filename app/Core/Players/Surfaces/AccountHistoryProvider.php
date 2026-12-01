<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Surfaces;

use DateTimeImmutable;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserActionLog;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Database\Entities\UserConsent;
use Flute\Core\Players\Contracts\PlayerHistoryProvider;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\HistoryCursor;
use Flute\Core\Players\Values\HistoryEvent;
use Flute\Core\Players\Values\HistoryPage;
use Flute\Core\Support\ElapsedTime;

/**
 * Site-account side of the player timeline: blocks, payments, balance moves, consents and audited actions.
 * Keyset pagination on time: the cursor is the oldest timestamp shown plus the events shown at that very second,
 * so events sharing the boundary second are neither lost nor repeated.
 */
final class AccountHistoryProvider implements PlayerHistoryProvider
{
    private const SOURCE = 'account';

    public function source(): string
    {
        return self::SOURCE;
    }

    public function events(Player $player, HistoryCursor $cursor): HistoryPage
    {
        $user = PlayerService::linkedUser($player);

        if ($user === null) {
            return HistoryPage::empty();
        }

        [$before, $seen] = $this->parseCursor($cursor->cursor);
        $limit = $cursor->limit;
        $fetch = $limit + count($seen);

        $events = array_merge(
            $this->blocks($user, $before, $fetch),
            $this->payments($user, $before, $fetch),
            $this->balance($user, $before, $fetch),
            $this->actions($user, $before, $fetch),
            $this->consents($user, $before, $fetch),
        );
        $events = array_values(array_filter($events, static fn(HistoryEvent $e): bool => !isset($seen[$e->id])));

        usort($events, static fn(HistoryEvent $a, HistoryEvent $b): int => $b->occurredAt <=> $a->occurredAt);

        $hasMore = count($events) > $limit;
        $events = array_slice($events, 0, $limit);

        $nextCursor = null;
        if ($hasMore && $events !== []) {
            $edge = end($events)->occurredAt->format(DateTimeImmutable::ATOM);
            $atEdge = $before?->format(DateTimeImmutable::ATOM) === $edge ? array_keys($seen) : [];
            foreach ($events as $event) {
                if ($event->occurredAt->format(DateTimeImmutable::ATOM) === $edge) {
                    $atEdge[] = $event->id;
                }
            }
            $nextCursor = $edge . '|' . implode(',', array_unique($atEdge));
        }

        return new HistoryPage(array_values($events), $nextCursor);
    }

    /** @return list<HistoryEvent> */
    private function blocks(User $user, ?DateTimeImmutable $before, int $limit): array
    {
        $out = [];
        foreach ($this->page(UserBlock::class, $user, 'blocked_from', $before, $limit, ['blockedBy']) as $block) {
            $until = $block->blockedUntil !== null
                ? $block->blockedUntil->format('d.m.Y H:i')
                : __('admin-users.status.forever');

            $out[] = new HistoryEvent(
                id: 'account.block:' . $block->id,
                source: self::SOURCE,
                title: __('admin-players.history.blocked', ['reason' => $block->reason]),
                occurredAt: $block->blockedFrom,
                description: __('admin-users.table.blocked_by')
                . ': '
                . ( $block->blockedBy->name ?? '—' )
                . ' · '
                . $until,
                icon: 'sl.linear.lock',
                tone: $block->isActive ? Badge::TONE_DANGER : Badge::TONE_NEUTRAL,
            );
        }

        return $out;
    }

    /** @return list<HistoryEvent> */
    private function payments(User $user, ?DateTimeImmutable $before, int $limit): array
    {
        $out = [];
        foreach ($this->page(PaymentInvoice::class, $user, 'created_at', $before, $limit, ['currency']) as $invoice) {
            $out[] = new HistoryEvent(
                id: 'account.invoice:' . $invoice->id,
                source: self::SOURCE,
                title: __('admin-players.history.payment', [
                    'amount' => number_format($invoice->amount, 2, '.', ' ') . ' ' . ( $invoice->currency->code ?? '' ),
                ]),
                occurredAt: $invoice->createdAt,
                description: trim($invoice->gateway . ' · ' . $invoice->transactionId, ' ·'),
                icon: 'sl.linear.banknote-2',
                tone: $invoice->isPaid ? Badge::TONE_SUCCESS : Badge::TONE_NEUTRAL,
            );
        }

        return $out;
    }

    /** @return list<HistoryEvent> */
    private function balance(User $user, ?DateTimeImmutable $before, int $limit): array
    {
        $currency = (string) config('lk.currency_view');

        $out = [];
        foreach ($this->page(BalanceHistory::class, $user, 'created_at', $before, $limit) as $row) {
            $sign = $row->amount >= 0 ? '+' : '';

            $out[] = new HistoryEvent(
                id: 'account.balance:' . $row->id,
                source: self::SOURCE,
                title: $sign . number_format($row->amount, 2, '.', ' ') . ' ' . $currency,
                occurredAt: $row->createdAt,
                description: (string) ( $row->description ?? '' ),
                icon: $row->amount >= 0 ? 'sl.linear.arrow-right-up' : 'sl.linear.arrow-right-down',
                tone: $row->amount >= 0 ? Badge::TONE_SUCCESS : Badge::TONE_NEUTRAL,
            );
        }

        return $out;
    }

    /** @return list<HistoryEvent> */
    private function actions(User $user, ?DateTimeImmutable $before, int $limit): array
    {
        $out = [];
        foreach ($this->page(UserActionLog::class, $user, 'created_at', $before, $limit) as $log) {
            $out[] = new HistoryEvent(
                id: 'account.log:' . $log->id,
                source: self::SOURCE,
                title: $this->actionTitle($log),
                occurredAt: $log->createdAt,
                description: '',
                icon: 'sl.linear.history',
                tone: $log->level === 'error' ? Badge::TONE_DANGER : Badge::TONE_NEUTRAL,
            );
        }

        return $out;
    }

    /** @return list<HistoryEvent> */
    private function consents(User $user, ?DateTimeImmutable $before, int $limit): array
    {
        $out = [];
        foreach ($this->page(UserConsent::class, $user, 'accepted_at', $before, $limit) as $consent) {
            $out[] = new HistoryEvent(
                id: 'account.consent:' . $consent->id,
                source: self::SOURCE,
                title: __('legal.consent.history', ['document' => __('legal.titles.' . $consent->document)]),
                occurredAt: $consent->acceptedAt,
                description: __('legal.consent.history_source.' . $consent->source),
                icon: 'sl.linear.check-circle',
            );
        }

        return $out;
    }

    /**
     * Action logs store raw keys (`events.profile_changed`) and often no message.
     * Translate when the key is known, otherwise humanize it — a timeline must
     * never print a dotted identifier at the user.
     */
    private function actionTitle(UserActionLog $log): string
    {
        if ($log->message !== null && $log->message !== '') {
            return $log->message;
        }

        $short = str_starts_with($log->action, 'events.') ? substr($log->action, 7) : $log->action;
        $key = 'admin-players.action.' . $short;
        $translated = __($key);

        if ($translated !== $key && $translated !== '') {
            return $translated;
        }

        return ucfirst(str_replace('_', ' ', $short));
    }

    /**
     * @template T of object
     * @param class-string<T> $entity
     * @param non-empty-string $column
     * @param list<string> $load relations drawn on every row
     * @return list<T>
     */
    private function page(
        string $entity,
        User $user,
        string $column,
        ?DateTimeImmutable $before,
        int $limit,
        array $load = [],
    ): array {
        $query = rep($entity)
            ->select()
            ->where('user_id', $user->id)
            ->orderBy($column, 'DESC')
            ->limit($limit + 1);
        foreach ($load as $relation) {
            $query->load($relation);
        }

        if ($before !== null) {
            $query->where($column, '<=', $before);
        }

        return $query->fetchAll();
    }

    /** @return array{0: ?DateTimeImmutable, 1: array<string, true>} the boundary second and the ids already shown at it */
    private function parseCursor(?string $cursor): array
    {
        if ($cursor === null || $cursor === '') {
            return [null, []];
        }

        [$at, $ids] = array_pad(explode('|', $cursor, 2), 2, '');
        try {
            $before = new DateTimeImmutable($at);
        } catch (\Throwable) {
            return [null, []];
        }
        // A cursor without ids is an older one: everything at its second was shown.
        if ($ids === '') {
            return [ElapsedTime::shift($before, -1), []];
        }

        return [$before, array_fill_keys(array_slice(array_filter(explode(',', $ids)), 0, 200), true)];
    }
}
