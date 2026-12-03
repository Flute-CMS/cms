<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;

/**
 * Newest paid top-ups as the recent-payments widget shows them: name, avatar, profile link, rounded amount, date.
 * Never an email, a gateway, a transaction id or the payer; hidden and temporary users are skipped.
 */
final class PurchasesRecentSource implements ComponentSource
{
    public function key(): string
    {
        return 'purchases_recent';
    }

    public function label(): string
    {
        return 'Recent top-ups';
    }

    public function description(): string
    {
        return 'latest paid balance top-ups, newest first: who (name, avatar, profile link), rounded amount in the site balance unit, when';
    }

    public function params(): array
    {
        return [];
    }

    public function fields(): array
    {
        return ['name', 'avatar', 'link', 'amount', 'currency', 'date', 'datetime'];
    }

    /** @mago-ignore analysis:mixed-assignment */
    public function rows(array $params, int $limit): array
    {
        $invoices = PaymentInvoice::query()
            ->where('isPaid', true)
            ->orderBy('paidAt', 'DESC')
            ->limit($limit * 3)
            ->load('user')
            ->fetchAll();
        $out = [];

        foreach ($invoices as $invoice) {
            if (!$invoice instanceof PaymentInvoice || !self::listed($invoice->user) || count($out) >= $limit) {
                continue;
            }

            $at = $invoice->paidAt ?? $invoice->createdAt;
            $out[] = self::person($invoice->user)
            + [
                'amount' => (int) round($invoice->amount),
                'currency' => self::currency(),
                'date' => $at->format('d.m.Y'),
                'datetime' => $at->format(DATE_ATOM),
            ];
        }

        return $out;
    }

    public static function listed(?User $user): bool
    {
        return $user instanceof User && !$user->hidden && !$user->isTemporary;
    }

    /** @return array{name: string, avatar: string, link: string} */
    public static function person(User $user): array
    {
        return [
            'name' => $user->name,
            'avatar' => $user->getAvatarUrl(),
            'link' => function_exists('url')
                ? (string) url('profile/' . $user->getUrl())
                : '/profile/' . $user->getUrl(),
        ];
    }

    public static function currency(): string
    {
        return function_exists('config') ? (string) config('lk.currency_view', '') : '';
    }
}
