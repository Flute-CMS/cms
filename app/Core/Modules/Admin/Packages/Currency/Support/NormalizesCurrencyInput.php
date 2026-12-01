<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Support;

use Flute\Admin\Packages\Payment\Support\GatewayCurrencies;
use Flute\Admin\Packages\Payment\Support\MoneyInput;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentGateway;

/**
 * Normalizers for the flat gateways[] multi-select; mirrors the legacy trait, which used payment_gateways_* checkboxes.
 */
trait NormalizesCurrencyInput
{
    /**
     * @return list<int>
     */
    protected function normalizeGatewayIds(mixed $value): array
    {
        $items = is_array($value) ? $value : ( $value === null || $value === '' ? [] : [$value] );
        $ids = [];

        foreach ($items as $item) {
            if (is_int($item) && $item > 0) {
                $ids[$item] = $item;
            } elseif (is_string($item) && ctype_digit($item) && (int) $item > 0) {
                $ids[(int) $item] = (int) $item;
            }
        }

        return array_values($ids);
    }

    protected function normalizeRateMode(mixed $value): string
    {
        return $value === 'auto' ? 'auto' : 'manual';
    }

    /**
     * Field errors for the numbers of the currency form: a value the column cannot
     * hold is reported, never clamped. An empty rate or markup is its default.
     *
     * @return array<string, string>
     */
    protected function numberErrors(PageContext $ctx, bool $isAuto): array
    {
        $errors = [];

        if (MoneyInput::amount($ctx->input('minimum_value')) === null) {
            $errors['minimum_value'] = __('admin-payment.errors.amount_range');
        }
        if (!$isAuto && $this->normalizeRate($ctx->input('exchange_rate')) === null) {
            $errors['exchange_rate'] = __('admin-payment.errors.rate_range');
        }
        if ($isAuto && $this->normalizePercent($ctx->input('rate_markup')) === null) {
            $errors['rate_markup'] = __('admin-payment.errors.percent_range');
        }

        return $errors;
    }

    protected function normalizeRate(mixed $value): ?float
    {
        return MoneyInput::blank($value) ? 1.0 : MoneyInput::rate($value);
    }

    protected function normalizePercent(mixed $value): ?float
    {
        return MoneyInput::blank($value) ? 0.0 : MoneyInput::percent($value);
    }

    /**
     * The picker posts a list; a comma-separated string is still read. Null = nothing posted.
     *
     * @return list<float>|null
     */
    protected function normalizePresetAmounts(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        if (!is_array($value)) {
            return null;
        }

        $amounts = [];
        foreach ($value as $amount) {
            $amount = is_scalar($amount) ? str_replace(',', '.', trim((string) $amount)) : '';
            if (is_numeric($amount) && (float) $amount > 0) {
                $amounts[] = (float) $amount;
            }
        }

        return $amounts === [] ? null : $amounts;
    }

    /**
     * Why one of the gateways cannot be offered in this currency (a gateway driver
     * names the currencies it charges in); null when every one can.
     *
     * @param list<int> $gatewayIds
     */
    protected function gatewayRefusal(array $gatewayIds, string $code): ?string
    {
        foreach ($gatewayIds as $id) {
            $gateway = PaymentGateway::findByPK($id);
            $refusal = $gateway !== null ? GatewayCurrencies::refusal($gateway->adapter, $code) : null;

            if ($refusal !== null) {
                return $refusal;
            }
        }

        return null;
    }
}
