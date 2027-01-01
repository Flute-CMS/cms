<?php

/*
 * Progress of an engine update for the admin page, which keeps polling it while the site is in maintenance.
 * Runs without the application: the update renames its files. The token travels in a header, never in the URL,
 * so it stays out of access logs. Steps that need the admin session (prepare, backup) run from the admin page.
 */

$base = dirname(__DIR__) . '/';
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');

$journal = @file_get_contents($base . 'storage/app/update/journal.json');
$journal = is_string($journal) ? json_decode($journal, true) : null;
$token = isset($_SERVER['HTTP_X_FLUTE_UPDATE_TOKEN']) ? (string) $_SERVER['HTTP_X_FLUTE_UPDATE_TOKEN'] : '';
$expected = is_array($journal) && isset($journal['token_sha256']) ? (string) $journal['token_sha256'] : '';
if ($token === '' || $expected === '' || !hash_equals($expected, hash('sha256', $token))) {
    http_response_code(404);
    echo '{}';
    exit();
}

$staged =
    $base . 'storage/app/update/' . basename((string) ( $journal['paths']['runner'] ?? '' )) . '/update-runner.php';
$runner = !empty($journal['paths']['runner']) && is_file($staged) ? $staged : $base . 'bootstrap/update-runner.php';
if (!is_file($runner)) {
    http_response_code(503);
    echo '{"error":"runner_missing"}';
    exit();
}
require_once $runner;

if (( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) === 'POST') {
    if (( $journal['phase'] ?? null ) === 'stuck' && FluteUpdateRunner::retryRollback($base)) {
        $journal = FluteUpdateRunner::read($base) ?? $journal;
    }
    if (!in_array($journal['phase'] ?? null, FluteUpdateRunner::APPLYING, true)) {
        http_response_code(409);
        echo json_encode(FluteUpdateRunner::status($journal), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit();
    }
    ignore_user_abort(true);
    $journal = FluteUpdateRunner::tick($base);
}

echo json_encode(FluteUpdateRunner::status($journal), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
