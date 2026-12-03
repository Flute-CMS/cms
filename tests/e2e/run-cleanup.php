<?php

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
define('FLUTE_START', microtime(true));
define('BASE_PATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
define('FLUTE_IONCUBE_AVAILABLE', false);
define('FLUTE_WORKER', false);
require dirname(__DIR__, 2) . '/vendor/autoload.php';
try {
    $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
    $db = dbal()->database('default');
    foreach (['redirects' => 'from_url', 'api_keys' => 'name'] as $t => $c) {
        $db->execute("DELETE FROM `flute_{$t}` WHERE `{$c}` LIKE 'e2e-%'");
    }
    $db->execute("DELETE FROM `flute_roles` WHERE `name` LIKE 'e2e-role-%'");
    $db->execute("DELETE FROM `flute_currencies` WHERE `code` LIKE 'E2E%'");
    $db->execute("DELETE FROM `flute_pages` WHERE `route` LIKE '/e2e-%'");
    $db->execute("DELETE FROM `flute_oauth_clients` WHERE `name` LIKE 'e2e-sweep-%'");
    $db->execute("DELETE FROM `flute_webhook_subscriptions` WHERE `url` LIKE 'https://example.com/e2e-%'");
    $db->execute("DELETE FROM `flute_avatar_frames` WHERE `name` LIKE 'e2e-sweep-%'");
    $db->execute("DELETE FROM `flute_server_groups` WHERE `name` LIKE 'e2e-sweep-%'");
    $db->execute("DELETE FROM `flute_promo_codes` WHERE `code` LIKE 'E2E%'");
    $db->execute(
        'DELETE FROM `flute_social_networks` WHERE `cooldown_time` = 1 AND `created_at` >= DATE_SUB(NOW(), INTERVAL 1 DAY)',
    );
    // Flow specs: their accounts and the invoices they opened.
    $flowUsers = "SELECT `id` FROM `flute_users` WHERE `login` LIKE 'e2e\\_u\\_%'";
    $db->execute("DELETE FROM `flute_payment_invoices` WHERE `user_id` IN ({$flowUsers})");
    $db->execute("DELETE FROM `flute_users` WHERE `login` LIKE 'e2e\\_u\\_%'");
    echo "cleanup done\n";
} catch (\Throwable $e) {
    echo 'FAIL: ' . $e->getMessage() . "\n";
    exit(1);
}
