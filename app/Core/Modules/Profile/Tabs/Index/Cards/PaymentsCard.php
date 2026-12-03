<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Index\Cards;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileOverviewCard;

class PaymentsCard extends ProfileOverviewCard
{
    private const LIMIT = 10;

    public function getId(): string
    {
        return 'payments';
    }

    public function getSection(): string
    {
        return 'payments';
    }

    public function getTitle(): string
    {
        return __('profile.overview.payments.title');
    }

    public function getSubtitle(): ?string
    {
        return __('profile.overview.payments.subtitle', [':count' => self::LIMIT]);
    }

    public function getIcon(): string
    {
        return 'sl.linear.bill-list';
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
        $invoices = PaymentInvoice::query()
            ->load(['currency', 'payer'])
            ->where('user_id', '=', (string) $user->id)
            ->orderBy('id', 'DESC')
            ->limit(self::LIMIT)
            ->fetchAll();

        $gateways = [];
        foreach (PaymentGateway::findAll() as $gateway) {
            $gateways[$gateway->adapter] = $gateway;
        }

        $paid = PaymentInvoice::query()
            ->where('user_id', '=', (string) $user->id)
            ->where('isPaid', true);

        return view('flute::partials.profile.overview.payments', [
            'user' => $user,
            'invoices' => $invoices,
            'gateways' => $gateways,
            'paidCount' => ( clone $paid )->count(),
            'paidTotal' => (float) $paid->sum('amount'),
        ])->render();
    }
}
