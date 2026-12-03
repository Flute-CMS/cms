<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Controllers;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Nette\Schema\ValidationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

#[Route('/api/lk')]
#[Middleware(['auth', 'site_mode:balance', 'csrf'])]
class PaymentFormController extends BaseController
{
    #[Post('/validate-promo')]
    public function validatePromo(FluteRequest $request): JsonResponse
    {
        try {
            $this->throttle('lk_validate_promo');

            logs()->debug('payments.form.validate_promo.start', [
                'is_ajax' => $request->isAjax(),
                'accept' => $request->headers->get('Accept'),
                'content_type' => $request->headers->get('Content-Type'),
            ]);

            $code = $this->normalizePromoCode($request->input('promoCode'));
            $amount = $this->normalizePaymentAmountForValidation($request->input('amount', 0));

            if ($code === null) {
                return $this->json(['valid' => false, 'error' => __('lk.promo_is_empty')]);
            }

            // Use a high amount for pre-validation when user hasn't entered amount yet,
            // so minimum_amount check doesn't reject valid promo codes prematurely.
            $validateAmount = $amount > 0 ? $amount : PHP_FLOAT_MAX;

            $details = payments()
                ->promo()
                ->validate(
                    $code,
                    user()->getCurrentUser()->id,
                    $validateAmount,
                    currency: is_string($request->input('currency')) ? $request->input('currency') : '',
                );

            return $this->json([
                'valid' => true,
                'type' => $details['type'],
                'value' => $details['value'],
                'message' => $details['message'],
            ]);
        } catch (PaymentPromoException $e) {
            return $this->json(['valid' => false, 'error' => __($e->getMessage())]);
        } catch (Throwable $e) {
            $message = is_debug() ? $e->getMessage() : __('def.unknown_error');

            return $this->json(['valid' => false, 'error' => $message]);
        }
    }

    #[Post('/purchase')]
    public function purchase(FluteRequest $request): JsonResponse
    {
        try {
            $this->throttle('lk_purchase');

            logs()->debug('payments.form.purchase.start', [
                'is_ajax' => $request->isAjax(),
                'accept' => $request->headers->get('Accept'),
                'content_type' => $request->headers->get('Content-Type'),
                'keys' => array_keys((array) $request->input()),
            ]);

            $gateway = $request->input('gateway');
            $currency = $request->input('currency');
            $amount = $this->normalizePaymentAmount($request->input('amount'));
            $promoCode = $this->normalizeOptionalPromoCode($request->input('promoCode', ''));
            $agree = (bool) $request->input('agree', false);
            $method = is_string($request->input('method')) && $request->input('method') !== ''
                ? (string) $request->input('method')
                : null;

            if ($amount === null || $promoCode === null) {
                return $this->json(['error' => __('def.unknown_error')], 422);
            }

            $valid = validator()->validate([
                'gateway' => $gateway,
                'currency' => $currency,
                'amount' => $amount,
                'promoCode' => $promoCode,
            ], [
                'gateway' => 'required|string',
                'currency' => 'required|string',
                'amount' => 'required|numeric|gt:0|max:' . config('lk.max_single_amount', 1000000),
                'promoCode' => 'nullable|string',
            ]);

            if (!$valid) {
                logs()->warning('payments.form.purchase.validation_failed', [
                    'gateway' => $gateway,
                    'currency' => $currency,
                    'amount' => $amount,
                ]);

                return $this->json(['error' => __('def.unknown_error')], 422);
            }

            if (config('lk.oferta_view') && !$agree) {
                logs()->warning('payments.form.purchase.agreement_required', [
                    'gateway' => $gateway,
                    'currency' => $currency,
                ]);

                return $this->json(['error' => __('lk.agree_required')], 422);
            }

            $amount = (float) $amount;

            $currencies = \Flute\Core\Database\Entities\Currency::findAll();
            $exchangeRate = 1;
            $minAmount = 0;

            foreach ($currencies as $cur) {
                if ($cur->code === $currency) {
                    $exchangeRate = $cur->exchange_rate;
                    $minAmount = $cur->minimum_value;

                    foreach ($cur->paymentGateways as $gw) {
                        if ($gw->adapter === $gateway && $gw->minimumAmount !== null) {
                            $minAmount = $gw->minimumAmount;
                        }
                    }

                    break;
                }
            }

            if ($amount < $minAmount) {
                logs()->warning('payments.form.purchase.min_amount_failed', [
                    'gateway' => $gateway,
                    'currency' => $currency,
                    'amount' => $amount,
                    'min_amount' => $minAmount,
                ]);

                return $this->json(['error' => __('lk.min_amount', ['sum' => $minAmount])], 422);
            }

            // A preselected payment method must be one the owner turned on, for this currency and sum.
            $row = PaymentGateway::findOne(['adapter' => (string) $gateway]);
            if (
                $method !== null
                && ( $row === null || !PaymentMethods::allowed($row, $method, (string) $currency, $amount) )
            ) {
                return $this->json(['error' => __('lk.method_unavailable'), 'field' => 'gateway'], 422);
            }

            if (!empty($promoCode)) {
                try {
                    payments()
                        ->promo()
                        ->validate($promoCode, user()->getCurrentUser()->id, $amount, currency: (string) $currency);
                } catch (PaymentPromoException $e) {
                    return $this->json(['error' => __($e->getMessage())], 422);
                }
            }

            $invoice = payments()
                ->processor()
                ->createInvoice($gateway, $amount, $promoCode, $currency, method: $method);

            logs()->info('payments.form.purchase.invoice_created', [
                'gateway' => $gateway,
                'currency' => $currency,
                'amount' => $amount,
                'transaction_id' => $invoice->transactionId,
            ]);

            $redirect = url("/payment/{$invoice->transactionId}")->get();

            return $this->json([
                'redirect' => $redirect,
                // The gateway opens its widget over the site: a client frames this address instead.
                'widget' => $row !== null && app(GatewayCheckout::class)->opensWidget($row)
                    ? $redirect . '?widget=1'
                    : null,
                'message' => __('lk.redirect'),
            ]);
        } catch (PaymentPromoException $e) {
            logs()->warning('payments.form.purchase.promo_failed', [
                'error' => $e->getMessage(),
            ]);

            return $this->json(['error' => $e->getMessage(), 'field' => 'promoCode'], 422);
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->getMessageObjects() as $error) {
                $messages[] = __($error->code, $error->variables);
            }

            logs()->warning('payments.form.purchase.schema_validation_failed', [
                'messages' => $messages,
            ]);

            return $this->json(['error' => implode(', ', $messages)], 422);
        } catch (PaymentException $e) {
            logs()->warning('payments.form.purchase.payment_failed', [
                'error' => $e->getMessage(),
            ]);

            return $this->json(['error' => $e->getMessage(), 'field' => 'amount'], 422);
        } catch (Throwable $e) {
            logs()->error($e);
            $message = is_debug() ? $e->getMessage() : 'def.unknown_error';

            return $this->json(['error' => $message], 500);
        }
    }

    protected function normalizePromoCode(mixed $code): ?string
    {
        if (!is_scalar($code)) {
            return null;
        }

        $code = trim((string) $code);

        return $code === '' ? null : $code;
    }

    protected function normalizeOptionalPromoCode(mixed $code): ?string
    {
        if ($code === null || $code === '') {
            return '';
        }

        return $this->normalizePromoCode($code);
    }

    protected function normalizePaymentAmount(mixed $amount): int|float|string|null
    {
        if (!is_scalar($amount)) {
            return null;
        }

        if (is_string($amount)) {
            $amount = str_replace([' ', "\u{00A0}"], '', $amount);
            $amount = str_replace(',', '.', $amount);
        }

        return match (true) {
            is_int($amount), is_float($amount), is_string($amount) => $amount,
            default => null,
        };
    }

    protected function normalizePaymentAmountForValidation(mixed $amount): float
    {
        $amount = $this->normalizePaymentAmount($amount);

        return is_numeric($amount) ? (float) $amount : 0.0;
    }
}
