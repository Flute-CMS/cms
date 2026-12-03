<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Processors\Concerns;

use Flute\Core\Modules\Payments\Events\PaymentFailedEvent;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Omnipay\Common\GatewayInterface;
use Omnipay\Common\Message\RequestInterface;
use Omnipay\Common\Message\ResponseInterface;

/** What the processor does with a gateway's answer to a legacy (Omnipay) callback. */
trait CompletesGatewayPayments
{
    /**
     * @throws PaymentException
     */
    protected function completePayment(GatewayInterface $gateway, array $input): ResponseInterface
    {
        if (method_exists($gateway, 'acceptNotification')) {
            $notification = $gateway->acceptNotification();

            if (!$notification instanceof RequestInterface) {
                throw new PaymentException('Gateway returned invalid notification response');
            }

            $response = $notification->send();

            if (!$response instanceof ResponseInterface) {
                throw new PaymentException('Gateway returned invalid notification response');
            }

            return $response;
        } elseif (method_exists($gateway, 'completePurchase')) {
            $input = $this->payloadNormalizer->normalize($input);

            $response = $gateway->completePurchase($input)->send();

            if (!$response instanceof ResponseInterface) {
                throw new PaymentException('Gateway returned invalid complete purchase response');
            }

            return $response;
        } elseif (method_exists($gateway, 'notification')) {
            $response = $gateway->notification(['request' => $input])->send();

            if (!$response instanceof ResponseInterface) {
                throw new PaymentException('Gateway returned invalid notification response');
            }

            return $response;
        }

        throw new PaymentException('Unsupported gateway');
    }

    /**
     * @param ResponseInterface $response Response from the gateway.
     *
     * @throws PaymentException
     */
    protected function processSuccessfulPayment(ResponseInterface $response, ?string $gatewayName = null): void
    {
        // Only the driver's verified answer names the invoice: a key looked up in the body is not covered by the
        // signature, and one signed payment would pay any number of invoices named beside it.
        $transactionId = $this->responseTransactionId($response);

        if ($transactionId === '') {
            logs()->warning('payments.legacy.transaction_id_unsigned', ['gateway' => $gatewayName]);

            throw new PaymentException('Unable to resolve transaction id from callback payload');
        }

        $paidAmount = null;
        if (method_exists($response, 'getAmount')) {
            $rawAmount = $response->getAmount();
            if ($rawAmount !== null && is_scalar($rawAmount)) {
                $normalized = str_replace(',', '.', (string) $rawAmount);
                if (preg_match('/-?\d+(?:\.\d+)?/', $normalized, $matches)) {
                    $paidAmount = (float) $matches[0];
                }
            }
        }

        if ($paidAmount === null) {
            $responseData = (array) $response->getData();
            $unsignedAmount = $this->completionResolver->resolveAmountFromGatewayData($responseData);

            if ($unsignedAmount !== null) {
                if ((bool) config('lk.allow_unsigned_amount_fallback', false)) {
                    logs()->warning('payments.unsigned_amount_fallback', [
                        'transaction_id' => $transactionId,
                        'amount' => $unsignedAmount,
                    ]);

                    $paidAmount = $unsignedAmount;
                } else {
                    logs()->warning('payments.unsigned_amount_rejected', [
                        'transaction_id' => $transactionId,
                        'hint' => 'driver returned no signature-verified amount; confirm the invoice manually or enable lk.allow_unsigned_amount_fallback for a trusted legacy gateway',
                    ]);
                }
            }
        }

        $paidCurrency = method_exists($response, 'getCurrency') ? $response->getCurrency() : null;

        $this->setInvoiceAsPaid(
            $transactionId,
            $paidAmount,
            $gatewayName,
            is_string($paidCurrency) ? trim($paidCurrency) : null,
        );
    }

    /**
     * @param ResponseInterface $response Response from the gateway.
     *
     * @throws PaymentException
     */
    protected function processFailedPayment(ResponseInterface $response): void
    {
        $this->dispatcher->dispatch(new PaymentFailedEvent($response), PaymentFailedEvent::NAME);
        $transactionId = $this->responseTransactionId($response);
        $this->auditPaymentEvent('payment.invoice.failed', $transactionId !== '' ? $transactionId : null, [
            'message' => $response->getMessage(),
            'successful' => $response->isSuccessful(),
        ]);

        throw new PaymentException($response->getMessage());
    }

    private function responseTransactionId(ResponseInterface $response): string
    {
        return method_exists($response, 'getTransactionId') ? trim((string) $response->getTransactionId()) : '';
    }
}
