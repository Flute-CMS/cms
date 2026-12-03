<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Controllers;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Whether an invoice is paid, for the window after a gateway widget said «paid»: money moves only by a verified notification or a poll.
 */
class PaymentStatusController extends BaseController
{
    #[Get('/payment/{transaction}/status', middleware: ['site_mode:balance', 'throttle:ip,120,60'])]
    public function show(string $transaction): Response
    {
        $invoice = PaymentInvoice::findOne(['transactionId' => $transaction]);
        if (!$invoice instanceof PaymentInvoice || !PaymentsViewController::canOpen($invoice)) {
            return new JsonResponse(['error' => 'not_found'], 404, ['Cache-Control' => 'no-store']);
        }

        return new JsonResponse(['paid' => (bool) $invoice->isPaid, 'status' => (string) $invoice->status], 200, [
            'Cache-Control' => 'no-store',
        ]);
    }
}
