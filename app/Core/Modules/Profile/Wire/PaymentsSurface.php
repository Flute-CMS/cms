<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Wire;

use Carbon\Carbon;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentInvoice;

/**
 * Profile payments table wire surface (paginated, read-only).
 */
final class PaymentsSurface extends AbstractProfileTableSurface
{
    /** @var array<string, string> */
    private array $gatewayNames = [];

    /** @var array<string, bool> adapter → still takes payments */
    private array $payable = [];

    public const SURFACE_ID = 'profile.payments';

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    protected function view(): string
    {
        return 'flute::components.profile-tabs.edit.payments.index';
    }

    public function viewData(PageContext $context): array
    {
        $userId = (string) user()->getCurrentUser()->id;

        $this->loadGatewayNames();

        $total = (int) PaymentInvoice::query()->where('user_id', '=', $userId)->count();
        [$page, $totalPages] = $this->resolvePage($context, $total);

        $rows = PaymentInvoice::query()
            ->load(['currency', 'promoCode'])
            ->where('user_id', '=', $userId)
            ->orderBy('id', 'DESC')
            ->limit($this->perPage)
            ->offset(( $page - 1 ) * $this->perPage)
            ->fetchAll();

        return [
            // Native flag must be present on the fragment-reload path too, not only on the initial paint.
            'native' => true,
            'wireSurface' => $this->id(),
            'wireFragment' => $this->fragmentId(),
            'groups' => $this->groupByDate($rows, fn(PaymentInvoice $row, Carbon $date) => $this->rowData($row, $date)),
            'hasRows' => $total > 0,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
            'rangeFrom' => $total > 0 ? ( ( $page - 1 ) * $this->perPage ) + 1 : 0,
            'rangeTo' => min($page * $this->perPage, $total),
        ];
    }

    private function rowData(PaymentInvoice $row, Carbon $date): array
    {
        $promo = null;
        if ($row->promoCode) {
            $promo = [
                'code' => $row->promoCode->code,
                'value' => $row->promoCode->value,
                'type' => $row->promoCode->type,
            ];
        }

        return [
            'gateway' => $this->resolveGatewayName($row->gateway),
            'transactionId' => $row->transactionId,
            'amount' => (float) $row->amount,
            'originalAmount' => (float) $row->originalAmount,
            'currency' => $row->currency ? $row->currency->code : config('lk.currency_view'),
            'promo' => $promo,
            'isPaid' => (bool) $row->isPaid,
            // Where a transfer staff check stands; any other unpaid invoice is simply unpaid.
            'status' => match (true) {
                in_array($row->status, ['review', 'deciding'], true) => 'review',
                $row->status === 'failed' && !empty($row->getAdditional()['review']['reason']) => 'failed',
                default => '',
            },
            // A method the owner turned off cannot take the invoice any more; a staff check still has a page.
            'payUrl' => ( $this->payable[$row->gateway] ?? false )
            || in_array($row->status, ['review', 'deciding', 'failed'], true)
                ? url('/payment/' . $row->transactionId)
                : null,
            'time' => $date->format('H:i'),
            'date' => $date->format('d.m.Y'),
        ];
    }

    private function loadGatewayNames(): void
    {
        $gateways = payments()->stored();

        foreach ($gateways as $gw) {
            $this->gatewayNames[$gw->adapter] = $gw->name;
            $this->payable[$gw->adapter] = $gw->enabled;
        }
    }

    private function resolveGatewayName(string $adapter): string
    {
        return $this->gatewayNames[$adapter] ?? $adapter;
    }
}
