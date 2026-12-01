<?php

declare(strict_types = 1);

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Payments\Controllers\PaymentsApiController;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\ReturningNativeGateway;

/*
 * Race worker for the gateway intake: delivers one signed notification after a shared start; prints <status>:<body>.
 *
 *   php gateway-intake-race-worker.php <startAt> <adapter> <tx> <amount> <secret> [mode]
 *
 * mode: webhook (default) | total (the amount is a running refund total)
 *     | return (the payer's return) | legacy-address | canonical-address (through the router)
 */

[, $startAt, $adapter, $tx, $amount, $secret] = $argv;
$mode = $argv[6] ?? 'webhook';

$uri = $mode === 'legacy-address' ? '/api/lk/handle/' . $adapter : '/api/payments/' . $adapter . '/webhook';

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = $uri;
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';
$app->get(DatabaseConnection::class)->getOrm();
$app->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, ReturningNativeGateway::class);

$request = FluteRequest::create(
    $uri,
    'POST',
    [
        'tx' => $tx,
        'amount' => $amount,
        'sign' => ReturningNativeGateway::sign($tx, $amount, $secret),
    ] + ( $mode === 'total' ? ['kind' => 'total'] : [] ),
    server: ['REMOTE_ADDR' => '198.51.100.20', 'HTTP_ACCEPT' => 'application/json'],
);

$routed = str_ends_with($mode, '-address');
if ($routed) {
    $router = $app->get(RouterInterface::class);
    $router->registerAttributeRoutesFromClass(PaymentsApiController::class);
    $app->bind(FluteRequest::class, $request);
} else {
    $intake = $app->get(GatewayIntake::class);
}

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    $response = $routed
        ? $router->dispatch($request)
        : $intake->handle(
            $adapter,
            $request,
            $mode === 'return' ? NotificationKind::Return : NotificationKind::Webhook,
        );
    echo $response->getStatusCode() . ':' . $response->getContent();
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
