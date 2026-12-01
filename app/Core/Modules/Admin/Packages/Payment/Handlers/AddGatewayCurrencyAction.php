<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\GatewayAddDraft;
use Flute\Admin\Packages\Payment\Support\GatewayCurrencies;
use Flute\Admin\Packages\Payment\Support\MoneyInput;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Currency;

/**
 * Wizard step 'Currency'. A missing site currency is created inline rather than sent to another page.
 */
final class AddGatewayCurrencyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $driver = (string) $ctx->input('driver', '');
        if (!GatewayAddDraft::allowsDriver($driver)) {
            return ActionResult::make()->location((string) url('/admin/payment/gateways/add?step=provider'));
        }

        $ids = [];
        foreach ((array) $ctx->input('currencies', []) as $id) {
            $picked = is_scalar($id) && ctype_digit((string) $id) ? Currency::findByPK((int) $id) : null;
            if (!$picked instanceof Currency) {
                continue;
            }

            $refusal = GatewayCurrencies::refusal($driver, (string) $picked->code);
            if ($refusal !== null) {
                return ActionResult::make()->validationErrors(['currencies' => $refusal]);
            }
            $ids[] = (int) $id;
        }

        $code = strtoupper(trim((string) $ctx->input('new_code', '')));
        if ($code !== '') {
            $refusal = GatewayCurrencies::refusal($driver, $code);
            if ($refusal !== null) {
                return ActionResult::make()->validationErrors(['new_code' => $refusal]);
            }
            if (!$ctx->can('admin.currency')) {
                return ActionResult::make()->validationErrors(['new_code' => __('def.action_forbidden')]);
            }
            if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
                return ActionResult::make()->validationErrors(['new_code' => __('admin-currency.fields.code.invalid')]);
            }

            $existing = Currency::findOne(['code' => $code]);
            if ($existing instanceof Currency) {
                $ids[] = $existing->id;
            } else {
                $rate = MoneyInput::rate($ctx->input('new_rate', '1'));
                if ($rate === null) {
                    return ActionResult::make()->validationErrors([
                        'new_rate' => __('admin-payment.wizard.currency.rate_invalid'),
                    ]);
                }
                $minimum = MoneyInput::amount($ctx->input('new_minimum', '1'));
                if ($minimum === null) {
                    return ActionResult::make()->validationErrors([
                        'new_minimum' => __('admin-payment.errors.amount_range'),
                    ]);
                }

                $currency = new Currency();
                $currency->code = $code;
                $currency->exchange_rate = $rate;
                $currency->minimum_value = $minimum;
                $currency->auto_rate = false;
                $currency->rate_markup = 0;
                $currency->save();

                cache()->delete('flute.currencies');
                ( new ContentAuditRecorder() )->currency('admin.currency.created', $currency);
                $ids[] = $currency->id;
            }
        }

        if ($ids === []) {
            return ActionResult::make()->validationErrors(['_form' => __('admin-payment.wizard.currency.pick_one')]);
        }

        $draft = GatewayAddDraft::get();
        // Another provider picked → a gateway saved for the previous one is not this wizard's any more.
        GatewayAddDraft::merge(['driver' => $driver, 'currencies' => array_values(array_unique($ids))]
        + ( ( $draft['driver'] ?? null ) !== $driver ? ['gateway' => null] : [] ));

        return ActionResult::make()->location((string) url('/admin/payment/gateways/add?step=keys'));
    }
}
