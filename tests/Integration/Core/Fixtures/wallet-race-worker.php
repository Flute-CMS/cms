<?php

declare(strict_types = 1);

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Services\BalanceTransferService;

/*
 * Race worker for WalletIntegrationTest: one balance transfer after a shared start; prints ok or the refusal.
 *
 *   php wallet-race-worker.php <startAt> <fromId> <toId> <amount>
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $from, $to, $amount] = $argv;

config()->set('lk.transfer_enabled', true);
config()->set('lk.transfer_min', 1);
config()->set('lk.transfer_max', 0);
config()->set('lk.transfer_daily_limit', 0);
config()->set('lk.transfer_fee_percent', 0);

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    app(BalanceTransferService::class)->transfer(
        User::findByPK((int) $from),
        User::findByPK((int) $to),
        (float) $amount,
    );
    echo 'ok';
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
