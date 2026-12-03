<?php

declare(strict_types = 1);

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Services\CodeRedemption;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Integration\Core\Fixtures\CodeNativeGateway;

/*
 * Race worker for CodeRedemptionIntegrationTest: one redemption; prints ok:<tx> or the refusal message.
 *
 *   php code-race-worker.php <startAt> <userId> <code>
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $userId, $code] = $argv;

$app->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, new CodeNativeGateway());
user()->setCurrentUser(User::findByPK((int) $userId));
$gateway = PaymentGateway::findOne(['adapter' => 'CodeNative']);

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    echo 'ok:' . app(CodeRedemption::class)->redeem($gateway, $code)->transactionId;
} catch (Throwable $e) {
    echo $e->getMessage();
}
