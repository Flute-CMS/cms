<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Index\Cards;

use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserActionLog;
use Flute\Core\Modules\Profile\Support\ProfileOverviewCard;

class ActivityCard extends ProfileOverviewCard
{
    private const LIMIT = 15;

    public function getId(): string
    {
        return 'activity';
    }

    public function getSection(): string
    {
        return 'activity';
    }

    public function getTitle(): string
    {
        return __('profile.overview.activity.title');
    }

    public function getSubtitle(): ?string
    {
        return __('profile.overview.activity.subtitle', [':count' => self::LIMIT]);
    }

    public function getIcon(): string
    {
        return 'sl.linear.history';
    }

    public function isWide(): bool
    {
        return true;
    }

    public function canView(User $user): bool
    {
        return (
            user()->isLoggedIn()
            && ( user()->id === $user->id || user()->can('admin.users') || user()->can('admin.users.view') )
        );
    }

    public function getContent(User $user): string
    {
        // Three sources: module action logs, the security audit log (entity=user) and paid top-ups.
        $events = [];

        foreach (UserActionLog::query()
            ->where('user_id', '=', (string) $user->id)
            ->orderBy('id', 'DESC')
            ->limit(self::LIMIT)
            ->fetchAll() as $log) {
            $events[] = ['action' => (string) $log->action, 'text' => $log->message ?: null, 'at' => $log->createdAt];
        }

        foreach (AuditLog::query()
            ->where('entity', 'user')
            ->where('entityId', (string) $user->id)
            ->orderBy('id', 'DESC')
            ->limit(self::LIMIT)
            ->fetchAll() as $log) {
            $events[] = ['action' => (string) $log->action, 'text' => null, 'at' => $log->createdAt];
        }

        foreach (PaymentInvoice::query()
            ->where('user_id', '=', (string) $user->id)
            ->where('isPaid', true)
            ->orderBy('id', 'DESC')
            ->limit(self::LIMIT)
            ->fetchAll() as $invoice) {
            $events[] = [
                'action' => 'payment.topup',
                'text' => number_format((float) $invoice->amount, 0, '.', ' ') . ' ' . config('lk.currency_view'),
                'at' => $invoice->paidAt ?? $invoice->createdAt,
            ];
        }

        usort(
            $events,
            static fn(array $a, array $b) => ( $b['at']?->getTimestamp() ?? 0 ) <=> ( $a['at']?->getTimestamp() ?? 0 ),
        );

        // Consecutive same events collapse into one row with a count, keeping the newest time.
        $grouped = [];
        $counts = [];
        foreach ($events as $event) {
            $last = array_key_last($grouped);
            if (
                $last !== null
                && $grouped[$last]['action'] === $event['action']
                && $grouped[$last]['text'] === $event['text']
            ) {
                $counts[$last]++;

                continue;
            }
            $grouped[] = $event;
            $counts[] = 1;
        }

        return view('flute::partials.profile.overview.activity', [
            'user' => $user,
            'events' => array_slice(
                array_map(
                    static fn(array $event, int $count): array => $event + ['count' => $count],
                    $grouped,
                    $counts,
                ),
                0,
                self::LIMIT,
            ),
        ])->render();
    }
}
