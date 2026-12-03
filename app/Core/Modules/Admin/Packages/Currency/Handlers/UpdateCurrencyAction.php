<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Handlers;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use Flute\Admin\Packages\Currency\Support\NormalizesCurrencyInput;
use Flute\Admin\Packages\Payment\Support\MoneyInput;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;

/**
 * Identity comes from the posted id, re-resolved server-side; the per-record gate runs before any mutation (IDOR).
 */
final class UpdateCurrencyAction
{
    use NormalizesCurrencyInput;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $currency = $id > 0 ? Currency::findByPK($id) : null;

        if ($currency === null) {
            return ActionResult::make()->toast(__('admin-currency.messages.currency_not_found'), 'error');
        }

        app(AdminAuthorization::class)->authorizeRecord($currency, 'currency.update', 'admin.currency');

        $code = strtoupper(trim((string) $ctx->input('code', '')));
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            return ActionResult::make()->validationErrors(['code' => __('admin-currency.fields.code.invalid')]);
        }

        $clash = Currency::query()->where('code', $code)->where('id', '!=', $currency->id)->count();
        if ($clash > 0) {
            return ActionResult::make()->validationErrors(['code' => __('admin-currency.messages.code_exists')]);
        }

        $isAuto = $this->normalizeRateMode($ctx->input('rate_mode')) === 'auto';

        $errors = $this->numberErrors($ctx, $isAuto);
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $gatewayIds = $this->normalizeGatewayIds($ctx->input('gateways'));
        if ($gatewayIds !== [] && !$this->gatewaysExist($gatewayIds)) {
            return ActionResult::make()->toast(__('admin-currency.messages.invalid_payment_gateways'), 'error');
        }

        $refusal = $this->gatewayRefusal($gatewayIds, $code);
        if ($refusal !== null) {
            return ActionResult::make()->validationErrors(['gateways' => $refusal]);
        }

        // Past invoices keep their currency: a new code would move them to another one after the fact.
        if ($code !== strtoupper($currency->code) && $currency->invoiced()) {
            return ActionResult::make()->validationErrors(['code' => __('admin-currency.messages.code_invoiced')]);
        }

        $rates = app(CurrencyRateService::class);
        $markup = (float) $this->normalizePercent($ctx->input('rate_markup'));
        $rate = null;
        if (
            $isAuto
            && (
                !$currency->auto_rate
                || $code !== strtoupper($currency->code)
                || $markup !== (float) $currency->rate_markup
            )
        ) {
            $rate = $rates->rateFor($code, $markup, $currency->id);
            if ($rate === null) {
                return ActionResult::make()->validationErrors([
                    'rate_mode' => __('admin-currency.messages.rates_fetch_error'),
                ]);
            }
        }

        $anchor = CurrencyRateService::anchorState();
        $currency->code = $code;
        $currency->minimum_value = (float) MoneyInput::amount($ctx->input('minimum_value'));
        $currency->auto_rate = $isAuto;

        if ($isAuto) {
            $currency->rate_markup = $markup;
            $currency->exchange_rate = $rate ?? $currency->exchange_rate;
        } else {
            $currency->exchange_rate = (float) $this->normalizeRate($ctx->input('exchange_rate'));
            $currency->rate_markup = 0;
        }

        $presets = $this->normalizePresetAmounts($ctx->input('preset_amounts'));
        if ($presets !== null) {
            $currency->setPresetAmounts($presets);
        } else {
            $currency->preset_amounts = null;
        }

        $currency->save();

        $currency->clearPayments();
        $this->attachGateways($currency, $gatewayIds);
        $currency->save();

        $moved = $rates->followAnchor($anchor);
        cache()->delete('flute.currencies');

        ( new ContentAuditRecorder() )->currency('admin.currency.updated', $currency);

        return SaveCurrencyAction::anchorNotice(
            ActionResult::make()->toast(__('admin-currency.messages.save_success'), 'success'),
            $moved,
        )
            ->closeSurface('currency-surface')
            ->reload('currencies-table')
            ->withDedicatedAudit();
    }

    /**
     * @param list<int> $ids
     */
    private function gatewaysExist(array $ids): bool
    {
        return PaymentGateway::query()->where('id', 'in', new Parameter($ids))->count() === count($ids);
    }

    /**
     * @param list<int> $ids
     */
    private function attachGateways(Currency $currency, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $gateways = PaymentGateway::query()->where('id', 'in', new Parameter($ids))->fetchAll();
        foreach ($gateways as $gateway) {
            $currency->addPayment($gateway);
        }
    }
}
