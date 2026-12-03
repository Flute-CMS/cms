<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Tables;

use Cycle\Database\Injection\Fragment;
use Flute\Admin\Packages\Payment\Support\PaymentProviders;
use Flute\Admin\UI\Table\Filter;
use Flute\Core\Database\Entities\PaymentInvoice;

/**
 * Toolbar filters for the invoices table: paid/unpaid status, gateway and registration period; keys must match the query mapping.
 */
final class InvoiceFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        return [
            Filter::choices('status', __('def.status'), [
                'paid' => (string) __('admin-payment.status.paid'),
                'unpaid' => (string) __('admin-payment.status.unpaid'),
                'review' => (string) __('admin-payment.status.review'),
                'rejected' => (string) __('admin-payment.status.rejected'),
                'expired' => (string) __('admin-payment.status.expired'),
            ]),
            Filter::make('gateway', __('admin-payment.table.payment_system'))
                ->remote('gateways')
                ->options(self::gatewayOptions()),
            Filter::period('period', ['7d', '30d', '90d', '365d']),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function gatewayOptions(): array
    {
        $options = [];
        $names = PaymentProviders::gatewayNames();

        $query = PaymentInvoice::query()->buildQuery();
        $query->columns([new Fragment('DISTINCT gateway')]);

        foreach ($query->fetchAll() as $row) {
            $gateway = (string) ( $row['gateway'] ?? '' );
            if ($gateway !== '') {
                $options[$gateway] = $names[$gateway] ?? $gateway;
            }
        }

        return $options;
    }
}
