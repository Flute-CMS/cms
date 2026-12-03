<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Processors;

/**
 * Aliases gateway spellings of the transaction reference and payer id to canonical keys; the first match wins.
 */
class NotificationPayloadNormalizer
{
    /**
     * @param array $input Raw request input.
     *
     * @return array Input with canonical transactionReference / payerId filled when present.
     */
    public function normalize(array $input): array
    {
        if (!isset($input['transactionReference'])) {
            if (isset($input['paymentId'])) {
                $input['transactionReference'] = $input['paymentId'];
            } elseif (isset($input['PaymentID'])) {
                $input['transactionReference'] = $input['PaymentID'];
            } elseif (isset($input['paymentID'])) {
                $input['transactionReference'] = $input['paymentID'];
            } elseif (isset($input['PAYMENTID'])) {
                $input['transactionReference'] = $input['PAYMENTID'];
            } elseif (isset($input['transaction_id'])) {
                $input['transactionReference'] = $input['transaction_id'];
            } elseif (isset($input['transactionId'])) {
                $input['transactionReference'] = $input['transactionId'];
            } elseif (isset($input['order_id'])) {
                $input['transactionReference'] = $input['order_id'];
            } elseif (isset($input['orderId'])) {
                $input['transactionReference'] = $input['orderId'];
            } elseif (isset($input['invoice_id'])) {
                $input['transactionReference'] = $input['invoice_id'];
            } elseif (isset($input['invoiceId'])) {
                $input['transactionReference'] = $input['invoiceId'];
            }
        }
        if (!isset($input['payerId'])) {
            if (isset($input['PayerID'])) {
                $input['payerId'] = $input['PayerID'];
            } elseif (isset($input['payerID'])) {
                $input['payerId'] = $input['payerID'];
            } elseif (isset($input['PAYERID'])) {
                $input['payerId'] = $input['PAYERID'];
            }
        }

        return $input;
    }
}
