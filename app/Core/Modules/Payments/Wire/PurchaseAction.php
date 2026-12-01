<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Wire;

use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;
use Flute\Core\Modules\Payments\Exceptions\PaymentRecipientException;
use Flute\Core\Modules\Payments\Exceptions\PaymentValidationException;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Modules\Payments\Recipients\GuestInvoices;
use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
use Flute\Core\Modules\Payments\Services\PaymentPromo;
use Nette\Schema\ValidationException;
use Throwable;

/**
 * Native-wire purchase (payment-init) handler.
 *
 * SECURITY: keep every guard below; the native path must not regress the high-risk payment-init flow:
 *   - throttle('lk_purchase')                       (rate-limit, per IP)
 *   - validator()->validate(... gt:0|max:lk.max_single_amount)
 *   - config('lk.oferta_view') => agree required    (terms acceptance gate)
 *   - server-side effective-minimum recompute       (PaymentAmountResolver, DB-trusted)
 *   - promo()->validate(code, userId, serverAmount) (per-user promo guard)
 *   - processor()->createInvoice(...)               (signed invoice creation)
 *
 * CSRF + auth are enforced upstream: the /wire POST runs under the `web`
 * middleware group (csrf + throttle) and the surface's authorize() requires an
 * authenticated user, or a guest when guest top-up is on — then the credited
 * account is resolved from `recipientType` + `recipient` here. The amount is ALWAYS recomputed from server input; the
 * client-sent amountToPay/amountToReceive are never trusted.
 */
final class PurchaseAction
{
    public function __construct(
        private readonly PaymentAmountResolver $resolver,
        private readonly ?PaymentRecipients $recipients = null,
    ) {
    }

    public function __invoke(PageContext $context): ActionResult
    {
        throttle('lk_purchase');

        $gateway = $this->str($context->input('gateway'));
        $currency = $this->str($context->input('currency'));
        $rawAmount = PaymentAmountResolver::normalizeAmount($context->input('amount'));
        $promoCode = $this->normalizePromo($context->input('promoCode'));
        $agree = $this->bool($context->input('agree'));
        $method = $this->str($context->input('method'));

        if ($rawAmount === null) {
            return ActionResult::make()->validationErrors(['amount' => __('def.unknown_error')]);
        }

        $ok = validator()->validate([
            'gateway' => $gateway,
            'currency' => $currency,
            'amount' => $rawAmount,
            'promoCode' => $promoCode,
        ], [
            'gateway' => 'required|string',
            'currency' => 'required|string',
            'amount' => 'required|numeric|gt:0|max:' . config('lk.max_single_amount', 1000000),
            'promoCode' => 'nullable|string',
        ]);

        if (!$ok) {
            return ActionResult::make()->validationErrors(['amount' => __('def.unknown_error')]);
        }

        if (!$this->resolver->isValidPair((string) $currency, (string) $gateway)) {
            return ActionResult::make()->validationErrors(['gateway' => __('def.unknown_error')]);
        }

        if (config('lk.oferta_view') && !$agree) {
            return ActionResult::make()->validationErrors(['agree' => __('lk.agree_required')]);
        }

        $serverAmount = (float) $rawAmount;

        // A guest names the account to credit; it is resolved here again and the
        // browser's preview is never trusted. Logged-in users top up themselves.
        $recipient = null;
        $recipientSource = null;
        if (!user()->isLoggedIn()) {
            $recipients = $this->recipients ?? app(PaymentRecipients::class);
            if (!$recipients->guestEnabled()) {
                return ActionResult::make()->validationErrors(['recipient' => __('lk.recipient.required')]);
            }

            try {
                $match = $recipients->resolve(
                    (string) $this->str($context->input('recipientType')),
                    (string) $this->str($context->input('recipient')),
                );
            } catch (PaymentRecipientException $e) {
                return ActionResult::make()->validationErrors(['recipient' => $e->getMessage()]);
            }

            $recipient = $match['user'];
            $recipientSource = $match['source'];
        }

        try {
            $minAmount = $this->resolver->effectiveMinimum((string) $currency, $gateway);
            if ($serverAmount < $minAmount) {
                return ActionResult::make()->validationErrors([
                    'amount' => __('lk.min_amount', ['sum' => $minAmount]),
                ]);
            }

            // A preselected payment method must be one the owner turned on, for this currency and sum.
            $row = $method !== null ? PaymentGateway::findOne(['adapter' => (string) $gateway]) : null;
            if (
                $method !== null
                && ( $row === null || !PaymentMethods::allowed($row, $method, (string) $currency, $rawAmount) )
            ) {
                return ActionResult::make()->validationErrors(['gateway' => __('lk.method_unavailable')]);
            }

            if ($promoCode !== '' && $promoCode !== null) {
                try {
                    $promoUserId = $recipient !== null ? $recipient->id : user()->getCurrentUser()->id;
                    payments()
                        ->promo()
                        ->validate($promoCode, $promoUserId, $serverAmount, currency: (string) $currency);
                } catch (PaymentPromoException $e) {
                    return ActionResult::make()->validationErrors([
                        'promoCode' => $recipient !== null && PaymentPromo::aboutAccount($e)
                            ? __('lk.promo_invalid')
                            : $e->getMessage(),
                    ]);
                }
            }

            $invoice = payments()
                ->processor()
                ->createInvoice(
                    (string) $gateway,
                    $serverAmount,
                    (string) $promoCode,
                    (string) $currency,
                    $recipient,
                    $recipient !== null ? $recipientSource : null,
                    $method,
                );

            if ($recipient !== null) {
                GuestInvoices::remember((string) $invoice->transactionId);
            }

            ( new PaymentAuditor() )->purchaseInitiated(
                $invoice,
                (string) $gateway,
                (string) $currency,
                $promoCode !== '' && $promoCode !== null,
            );

            return ActionResult::make()
                ->toast(__('lk.redirect'), 'success')
                ->redirect((string) url("/payment/{$invoice->transactionId}"))
                ->withDedicatedAudit();
        } catch (PaymentPromoException $e) {
            return ActionResult::make()->validationErrors(['promoCode' => $e->getMessage()]);
        } catch (PaymentValidationException $e) {
            return ActionResult::make()->validationErrors([$e->getField() => $e->getMessage()]);
        } catch (ValidationException $e) {
            $result = ActionResult::make();
            foreach ($e->getMessageObjects() as $error) {
                $result->toast(__($error->code, $error->variables), 'error');
            }

            return $result;
        } catch (PaymentException $e) {
            return ActionResult::make()->validationErrors(['amount' => $e->getMessage()]);
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->validationErrors(['amount' => __('def.unknown_error')]);
        }
    }

    private function str(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function bool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function normalizePromo(mixed $code): ?string
    {
        if ($code === null || $code === '') {
            return '';
        }

        if (!is_scalar($code)) {
            return null;
        }

        $code = trim((string) $code);

        return $code === '' ? '' : $code;
    }
}
