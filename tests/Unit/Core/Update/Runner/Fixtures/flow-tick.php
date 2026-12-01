<?php

declare(strict_types = 1);

/**
 * Drives the journal of the site in SITE_BASE until it ends, the way the entry points do, with the app-side steps
 * answered by the stager and a stand-in for migrate, verify and finish. FLUTE_UPDATE_FAULT kills it at a step.
 */

use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Runner\Stager;
use Flute\Core\Update\Security\ReleaseKeys;

$root = dirname(__DIR__, 6);
require $root . '/vendor/autoload.php';
require_once $root . '/bootstrap/update-switch.php';

$base = FluteUpdateRunner::base((string) getenv('SITE_BASE'));
// Sites silence warnings all the time; the one left as error_get_last() must not pass for why a step died.
@file_get_contents($base . 'no-such-file');
$stager = new Stager($base, new SignedRelease(new ReleaseKeys([
    'core-test' => ['key' => (string) getenv('FLOW_PUBLIC_KEY'), 'scope' => 'core'],
])));

$smoke = static function (array $j) use ($base): array {
    $live = trim((string) @file_get_contents($base . 'app/Core/VERSION'));
    if ($live !== $j['to']) {
        throw new RuntimeException('stale_code: the site runs ' . $live);
    }

    return $j;
};

$finish = static function (array $j) use ($base): array {
    $releases = $base . FluteUpdateSwitch::RELEASES;
    @mkdir($releases, 0o775, true);
    $target = (string) file_get_contents(
        ( $j['mode'] ?? 'update' ) === 'restore'
            ? $releases . '/' . $j['to'] . '.json'
            : $base . $j['paths']['stage'] . '/flute-release.json',
    );
    file_put_contents($releases . '/' . $j['to'] . '.json', $target);
    file_put_contents($base . FluteUpdateSwitch::INSTALLED, $target);
    $history = json_decode((string) @file_get_contents($base . 'storage/app/update/history.json'), true) ?: [];
    $history[] = ['id' => $j['id'], 'mode' => $j['mode'], 'from' => $j['from'], 'to' => $j['to'], 'at' => time()];
    file_put_contents($base . 'storage/app/update/history.json', json_encode($history));

    return $j;
};

$appSteps = static function (string $phase, string $step, array $j) use ($stager, $smoke, $finish): array {
    $deadline = microtime(true) + 5;

    return match ($phase . ':' . $step) {
        'prepare:fetch', 'prepare:extract', 'prepare:hashes', 'prepare:modified' => $stager->{$step}($j, $deadline),
        'prepare:verify', 'prepare:runner' => $stager->{$step}($j),
        'verify:smoke' => $smoke($j),
        'finish:finish' => $finish($j),
        default => $j,
    };
};

// Drain and opcache would wait on the clock; the rest is the real switch.
$runnerSteps = static function (string $phase, string $step, array $j, float $deadline): array {
    if ($step === 'drain') {
        $j['drain_until'] = time();

        return $j;
    }
    if ($step === 'opcache' || $step === 'close') {
        return $j;
    }
    $method = $phase === 'rollback' ? 'undo' . ucfirst($step) : $step;

    return FluteUpdateSwitch::$method(FluteUpdateRunner::base((string) getenv('SITE_BASE')), $j, $deadline);
};

for ($i = 0; $i < 200; $i++) {
    $journal = FluteUpdateRunner::tick($base, 5.0, $appSteps, $runnerSteps);
    if (in_array($journal['phase'] ?? null, FluteUpdateRunner::TERMINAL, true)) {
        break;
    }
}

echo $journal['phase'] ?? 'none';
