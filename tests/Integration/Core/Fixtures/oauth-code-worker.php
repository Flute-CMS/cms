<?php

declare(strict_types = 1);

use Flute\Core\Api\OAuth\OAuthServer;

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/oauth/token';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $code, $clientId, $verifier, $redirect] = $argv;

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    app(OAuthServer::class)->exchangeAuthorizationCode([
        'code' => $code,
        'client_id' => $clientId,
        'code_verifier' => $verifier,
        'redirect_uri' => $redirect,
    ]);
    echo '1';
} catch (Throwable) {
    echo '0';
}
