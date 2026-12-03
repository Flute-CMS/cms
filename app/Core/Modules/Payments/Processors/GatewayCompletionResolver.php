<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Processors;

use Flute\Core\Database\Entities\PaymentInvoice;

/**
 * Pure resolver for gateway callback payloads: extracts the internal invoice
 * transaction id and the paid amount from arbitrary request/response shapes.
 */
class GatewayCompletionResolver
{
    /**
     * Fallback: extract paid amount from gateway response data (already validated
     * by the gateway, e.g. signature-checked) when getAmount() is not implemented.
     */
    public function resolveAmountFromGatewayData(array $data): ?float
    {
        $keys = [
            'sum',
            'amount',
            'payment_amount',
            'paymentAmount',
            'Amount',
            'Sum',
            'AMOUNT',
            'SUM',
            'total',
            'Total',
        ];

        foreach ($keys as $key) {
            if (!array_key_exists($key, $data) || !is_scalar($data[$key])) {
                continue;
            }

            $normalized = str_replace(',', '.', trim((string) $data[$key]));

            if (is_numeric($normalized)) {
                return (float) $normalized;
            }
        }

        return null;
    }

    public function resolveTransactionId(array $input, array $responseData = []): string
    {
        foreach ($this->collectTransactionIdCandidates($responseData, $input) as $candidate) {
            if (PaymentInvoice::findOne(['transactionId' => $candidate])) {
                return $candidate;
            }
        }

        if (!(bool) config('lk.allow_legacy_payment_callback_lookup', false)) {
            return '';
        }

        foreach ([$input, $responseData] as $source) {
            $lookupCount = 0;
            foreach ($source as $value) {
                $resolved = $this->resolveTransactionIdFromValue($value, $lookupCount);
                if ($resolved !== '') {
                    logs()->warning('payments.legacy_transaction_lookup', [
                        'transaction_id' => $resolved,
                    ]);

                    return $resolved;
                }
            }
        }

        return '';
    }

    /**
     * @return list<string>
     */
    public function collectTransactionIdCandidates(array ...$sources): array
    {
        $candidateKeys = [
            'transactionId',
            'transaction_id',
            'transactionReference',
            'transaction_reference',
            'order_id',
            'orderId',
            'OrderId',
            'merchant_order_id',
            'merchantOrderId',
            'invoice',
            'invoice_id',
            'invoiceId',
            'inv_id',
            'payment_id',
            'paymentId',
        ];

        $candidates = [];
        foreach ($sources as $source) {
            foreach ($candidateKeys as $key) {
                if (!array_key_exists($key, $source) || !is_scalar($source[$key])) {
                    continue;
                }

                $candidate = trim((string) $source[$key]);
                if ($candidate === '' || isset($candidates[$candidate])) {
                    continue;
                }

                $candidates[$candidate] = $candidate;
            }
        }

        return array_values($candidates);
    }

    /**
     * Best-effort recursive extraction for unknown gateway payload shapes.
     * Limited to 20 DB lookups to prevent DoS.
     */
    private function resolveTransactionIdFromValue(mixed $value, int &$lookupCount): string
    {
        if ($lookupCount >= 20) {
            return '';
        }

        if (is_array($value)) {
            foreach ($value as $nested) {
                $resolved = $this->resolveTransactionIdFromValue($nested, $lookupCount);
                if ($resolved !== '') {
                    return $resolved;
                }
            }

            return '';
        }

        if (!is_scalar($value)) {
            return '';
        }

        $text = trim((string) $value);
        if ($text === '') {
            return '';
        }

        $lookupCount++;
        if (PaymentInvoice::findOne(['transactionId' => $text])) {
            return $text;
        }

        if (preg_match_all('/\d{8,}/', $text, $matches)) {
            foreach ($matches[0] as $digitsCandidate) {
                $lookupCount++;
                if ($lookupCount >= 20) {
                    return '';
                }

                if (PaymentInvoice::findOne(['transactionId' => $digitsCandidate])) {
                    return $digitsCandidate;
                }
            }
        }

        return '';
    }
}
