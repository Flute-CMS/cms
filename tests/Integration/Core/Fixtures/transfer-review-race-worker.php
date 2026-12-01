<?php

declare(strict_types = 1);

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Review\TransferReviews;

/*
 * Race worker for a staff decision on a transfer request; prints ok or the refusal.
 *
 *   php transfer-review-race-worker.php <startAt> <invoiceId> <staffUserId> <confirm|reject>
 */

[, $startAt, $invoiceId, $staffId, $action] = $argv;

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/staff';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';
$app->get(DatabaseConnection::class)->getOrm();

$invoice = PaymentInvoice::query()
    ->load(['user', 'payer'])
    ->where('id', (int) $invoiceId)
    ->fetchOne();
$staff = User::findByPK((int) $staffId);
$reviews = $app->get(TransferReviews::class);

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    $action === 'reject' ? $reviews->reject($invoice, $staff, 'race') : $reviews->confirm($invoice, $staff);
    echo 'ok';
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
