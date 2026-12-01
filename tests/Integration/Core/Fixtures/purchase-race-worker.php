<?php

declare(strict_types = 1);

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Services\Purchase;

/*
 * Race worker for PurchaseIntegrationTest: one balance purchase; prints `new:<purchaseId>`, `replayed:<purchaseId>` or the refusal.
 * `refund` returns <price> of that purchase and prints `refunded:<total returned>`; `stock` takes one unit off the shared row.
 *
 *   php purchase-race-worker.php <startAt> <userId> <price> <source> <reference> [refund [refundKey]|stock]
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $userId, $price, $source, $reference] = $argv;
$mode = $argv[6] ?? 'run';

$user = User::findByPK((int) $userId);

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    if ($mode === 'refund') {
        echo
            'refunded:'
                . Purchase::refund(
                    $source,
                    $reference,
                    amount: (float) $price,
                    refundKey: $argv[7] ?? null,
                )->refundedAmount
        ;

        return;
    }

    $deliver = $mode === 'stock'
        ? static function () use ($reference): void {
            // A locking read of a key that is not there, then its insert: the pair that deadlocks on an index gap.
            db()->query('SELECT id FROM purchase_race_stock WHERE ref = ? FOR UPDATE', [$reference])->fetchAll();
            db()->execute('INSERT INTO purchase_race_stock (ref, n) VALUES (?, 0)', [$reference]);
            db()->execute("UPDATE purchase_race_stock SET n = n - 1 WHERE ref = 'stock'");
        }
        : static fn(): null => null;
    $result = Purchase::run($user, (float) $price, $source, $reference, $deliver);
    echo ( $result->replayed ? 'replayed:' : 'new:' ) . $result->purchaseId;
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
