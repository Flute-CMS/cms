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
 * Validates code, minimum and (manual mode) the rate; verifies gateway ids; persists and busts the public cache.
 * Authorization runs through AdminAuthorization (policy where present, else admin.currency).
 */
final class SaveCurrencyAction
{
    use NormalizesCurrencyInput;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $code = strtoupper(trim((string) $ctx->input('code', '')));
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            return ActionResult::make()->validationErrors(['code' => __('admin-currency.fields.code.invalid')]);
        }

        if (Currency::query()->where('code', $code)->count() > 0) {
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

        $rates = app(CurrencyRateService::class);
        $markup = $isAuto ? (float) $this->normalizePercent($ctx->input('rate_markup')) : 0.0;
        // A market-rate currency is never published before it has a real rate.
        $rate = $isAuto ? $rates->rateFor($code, $markup) : (float) $this->normalizeRate($ctx->input('exchange_rate'));
        if ($rate === null) {
            return ActionResult::make()->validationErrors([
                'rate_mode' => __('admin-currency.messages.rates_fetch_error'),
            ]);
        }

        $anchor = CurrencyRateService::anchorState();
        $currency = new Currency();
        $currency->code = $code;
        $currency->minimum_value = (float) MoneyInput::amount($ctx->input('minimum_value'));
        $currency->exchange_rate = $rate;
        $currency->auto_rate = $isAuto;
        $currency->rate_markup = $markup;

        $presets = $this->normalizePresetAmounts($ctx->input('preset_amounts'));
        if ($presets !== null) {
            $currency->setPresetAmounts($presets);
        }

        app(AdminAuthorization::class)->authorizeRecord($currency, 'currency.create', 'admin.currency');

        $currency->save();
        $this->attachGateways($currency, $gatewayIds);
        $currency->save();

        $moved = $rates->followAnchor($anchor);
        cache()->delete('flute.currencies');

        ( new ContentAuditRecorder() )->currency('admin.currency.created', $currency);

        return self::anchorNotice(
            ActionResult::make()->toast(__('admin-currency.messages.save_success'), 'success'),
            $moved,
        )
            ->closeSurface('currency-surface')
            ->reload('currencies-table')
            ->withDedicatedAudit();
    }

    /**
     * Tells the admin when market rates now follow another currency, and when they could not be counted again.
     *
     * @param array{anchor: ?string, stale: bool} $moved from {@see CurrencyRateService::followAnchor()}
     */
    public static function anchorNotice(ActionResult $result, array $moved): ActionResult
    {
        if ($moved['anchor'] !== null) {
            $result->toast(__('admin-currency.messages.anchor_changed', [':code' => $moved['anchor']]), 'warning');
        }

        return $moved['stale'] ? $result->toast(__('admin-currency.messages.rates_fetch_error'), 'warning') : $result;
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
