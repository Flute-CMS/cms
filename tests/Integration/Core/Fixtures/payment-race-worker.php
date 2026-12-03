<?php

declare(strict_types = 1);

use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;

/*
 * Race worker for PaymentMoneyRaceTest: one money operation on an invoice; prints ok or the refusal.
 *
 *   php payment-race-worker.php <startAt> <credit|refund|dispute> <transactionId>
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $mode, $tx] = $argv;

$processor = payments()->processor();

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    match ($mode) {
        'credit' => $processor->setInvoiceAsPaidManually($tx),
        'refund' => $processor->applyReversal(
            new PaymentReversal(PaymentReversalType::Refund, $tx, 'race-' . $tx, 10000),
        ),
        'dispute' => $processor->applyReversal(
            new PaymentReversal(PaymentReversalType::DisputeLost, $tx, 'race-' . $tx, 10000),
        ),
    };
    echo 'ok';
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
