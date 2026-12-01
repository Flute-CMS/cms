<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Home;

use Carbon\Carbon;
use Flute\Admin\UI\Home\Contracts\HomeWidgetProvider;
use Flute\Admin\UI\Home\HomeActor;
use Flute\Admin\UI\Home\HomeWidget;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\PaymentInvoice;
use Throwable;

/**
 * Last paid invoices as rows of the home activity feed, merged by time with sign-ups and bans.
 */
final class PaymentHomeProvider implements HomeWidgetProvider
{
    public function widgets(HomeActor $actor): array
    {
        return [
            HomeWidget::feed('core.feed.payments', 'admin.payments', 70, null, fn(): Component => $this->feed()),
        ];
    }

    private function feed(): Component
    {
        $feed = Component::make('home-feed', 'home-feed-payments');

        try {
            $invoices = PaymentInvoice::query()
                ->where('isPaid', true)
                ->load('user')
                ->load('currency')
                ->orderBy('paidAt', 'DESC')
                ->limit(5)
                ->fetchAll();
        } catch (Throwable) {
            return $feed;
        }

        $rows = [];
        foreach ($invoices as $invoice) {
            $userId = (int) ( $invoice->user->id ?? 0 );
            $name = (string) ( $invoice->user->name ?? '' );
            if ($userId <= 0 || $name === '') {
                continue;
            }

            $paidAt = $invoice->paidAt ?? $invoice->createdAt;
            // `amount` is the balance credit; the payer paid `originalAmount` in the invoice currency.
            $amount =
                number_format($invoice->currency ? $invoice->originalAmount : $invoice->amount, 2, '.', ' ')
                . ' '
                . (string) ( $invoice->currency->code ?? config('lk.currency_view', '') );

            $rows[] = Component::make('feed-row', 'home-feed-invoice-' . (int) $invoice->id)->props([
                'icon' => 'sl.linear.card',
                'actor' => $name,
                'text' => __('admin-home.feed.paid', ['amount' => $amount]),
                'chip' => 'admin-home.feed.chip_payments',
                'time' => Carbon::instance($paidAt)->diffForHumans(),
                'ts' => $paidAt->getTimestamp(),
                'href' => (string) url('/admin/payment/invoices/' . (int) $invoice->id),
            ]);
        }

        return $feed->children($rows);
    }
}
