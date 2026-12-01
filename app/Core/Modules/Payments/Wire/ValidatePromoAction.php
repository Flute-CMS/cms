<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Wire;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Payments\Enums\PromoType;
use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;
use Flute\Core\Modules\Payments\Exceptions\PaymentRecipientException;
use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
use Flute\Core\Modules\Payments\Services\PaymentPromo;
use Throwable;

/**
 * Native-wire promo validation handler.
 *
 * SECURITY: throttled per IP (lk_validate_promo); the promo guard runs server-side, with the identity from the session, never the request body.
 *
 * The client trusts the returned bonus for display only: PurchaseAction re-validates the promo server-side.
 */
final class ValidatePromoAction
{
    public function __construct(
        private readonly PaymentAmountResolver $resolver,
    ) {
    }

    public function __invoke(PageContext $context): ActionResult
    {
        throttle('lk_validate_promo');

        $code = $this->normalize($context->input('promoCode'));
        $rawAmount = PaymentAmountResolver::normalizeAmount($context->input('amount'));
        $amount = is_numeric($rawAmount) ? (float) $rawAmount : 0.0;
        $currency = is_string($context->input('currency')) ? (string) $context->input('currency') : '';

        if ($code === null) {
            return ActionResult::make()->validationErrors(['promoCode' => __('lk.promo_is_empty')]);
        }

        // Without an amount yet, a high one: a valid promo must not fail minimum_amount early.
        $validateAmount = $amount > 0 ? $amount : PHP_FLOAT_MAX;

        try {
            // A promo belongs to the credited account, so a guest's code is checked
            // against the recipient they named (the purchase checks it again).
            $userId = user()->isLoggedIn()
                ? user()->getCurrentUser()->id
                : app(PaymentRecipients::class)->resolve(
                    is_string($context->input('recipientType')) ? $context->input('recipientType') : '',
                    is_string($context->input('recipient')) ? $context->input('recipient') : '',
                )['user']->id;

            $details = payments()->promo()->validate($code, $userId, $validateAmount, currency: $currency);

            // A flat bonus is shown before any amount is typed; with an amount the
            // preview is the credit's own calculation on the credit's own base.
            $promoBonus = $amount > 0
                ? PromoType::bonusOf($details, $this->resolver->invoiceAmount($currency, $amount))
                : ( $details['type'] === 'amount' ? (float) $details['value'] : 0.0 );

            return ActionResult::make()->event('flute:lk.promo', [
                'valid' => true,
                'type' => $details['type'],
                'value' => $details['value'],
                'message' => $details['message'],
                'bonus' => $promoBonus,
            ]);
        } catch (PaymentPromoException $e) {
            return ActionResult::make()->validationErrors([
                'promoCode' => !user()->isLoggedIn() && PaymentPromo::aboutAccount($e)
                    ? __('lk.promo_invalid')
                    : __($e->getMessage()),
            ]);
        } catch (PaymentRecipientException) {
            return ActionResult::make()->validationErrors(['promoCode' => __('lk.recipient.promo_needs_recipient')]);
        } catch (Throwable $e) {
            logs()->error($e);

            $message = is_debug() ? ( $e->getMessage() ?: __('def.unknown_error') ) : __('def.unknown_error');

            return ActionResult::make()->validationErrors(['promoCode' => $message]);
        }
    }

    private function normalize(mixed $code): ?string
    {
        if (!is_scalar($code)) {
            return null;
        }

        $code = trim((string) $code);

        return $code === '' ? null : $code;
    }
}
