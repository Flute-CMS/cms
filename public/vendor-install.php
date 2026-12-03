<?php

declare(strict_types=1);

/**
 * Worker endpoint for the bootstrap vendor installer.
 *
 * GET reports the current state, POST advances it by one time-sliced step. It
 * is unauthenticated on purpose: without vendor/ there is no session, no
 * database and no admin to authenticate against. It is inert whenever
 * vendor/autoload.php exists, only ever writes into storage/app and vendor/,
 * and downloads exclusively from GitHub with a checksum check.
 */

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Robots-Tag: noindex');

$basePath = dirname(__DIR__) . DIRECTORY_SEPARATOR;

require_once $basePath . 'bootstrap/vendor-installer.php';

if (flute_vendor_installed($basePath)) {
    echo json_encode(['phase' => 'done', 'message' => flute_service_text('p_installed'), 'percent' => 100, 'done' => true, 'error' => null]);
    exit;
}

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

if ($isPost && isset($_GET['reset'])) {
    flute_vendor_reset($basePath);
    echo json_encode(['phase' => 'resolve', 'message' => flute_service_text('p_restarting'), 'percent' => 0, 'done' => false, 'error' => null]);
    exit;
}

$state = $isPost ? flute_vendor_tick($basePath) : flute_vendor_state($basePath);

echo json_encode([
    'phase' => $state['phase'],
    'message' => flute_vendor_progress_message($state),
    'percent' => flute_vendor_progress_percent($state),
    'done' => $state['phase'] === 'done',
    'error' => $state['error'],
]);

/**
 * Weighted so the bar keeps moving through the two long phases instead of
 * sitting still while a 40 MB archive downloads.
 */
function flute_vendor_progress_percent(array $state): int
{
    switch ($state['phase']) {
        case 'resolve':
            return 2;
        case 'download':
            $size = (int) $state['size'];
            $done = (int) $state['downloaded'];

            return $size > 0 ? (int) min(60, 5 + (55 * $done / $size)) : 5;
        case 'verify':
            return 62;
        case 'extract':
            $total = (int) $state['extract_total'];
            $index = (int) $state['extract_index'];

            return $total > 0 ? (int) min(95, 65 + (30 * $index / $total)) : 65;
        case 'swap':
            return 96;
        case 'cleanup':
            return 98;
        case 'done':
            return 100;
        default:
            return 0;
    }
}

function flute_vendor_progress_message(array $state): string
{
    switch ($state['phase']) {
        case 'resolve':
            return flute_service_text('p_resolve');
        case 'download':
            $size = (int) $state['size'];
            $done = (int) $state['downloaded'];
            $suffix = $size > 0
                ? ' ' . flute_vendor_megabytes($done) . ' / ' . flute_vendor_megabytes($size) . ' MB'
                : '';

            return flute_service_text('p_download') . $suffix;
        case 'verify':
            return flute_service_text('p_verify');
        case 'extract':
            return flute_service_text('p_extract', ['done' => (int) $state['extract_index'], 'total' => (int) $state['extract_total']]);
        case 'swap':
            return flute_service_text('p_swap');
        case 'cleanup':
            return flute_service_text('p_cleanup');
        case 'done':
            return flute_service_text('p_done');
        default:
            return is_string($state['message']) ? $state['message'] : '';
    }
}

function flute_vendor_megabytes(int $bytes): string
{
    return number_format($bytes / 1048576, 1);
}
