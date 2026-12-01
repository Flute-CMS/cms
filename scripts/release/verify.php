<?php

declare(strict_types = 1);

use Flute\Core\Update\Exceptions\ReleaseVerificationException;
use Flute\Core\Update\Package\SignedRelease;
use Flute\Core\Update\Security\ReleaseKeys;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if ($argc !== 2) {
    fwrite(STDERR, "usage: php scripts/release/verify.php <zip>\n");
    exit(2);
}

$zipPath = $argv[1];
$sidecar = json_decode((string) @file_get_contents($zipPath . '.sig.json'), true);

if (!is_array($sidecar)) {
    fwrite(STDERR, "verify: no readable {$zipPath}.sig.json\n");
    exit(1);
}

try {
    $manifest = ( new SignedRelease(new ReleaseKeys()) )->verify($zipPath, $sidecar);
    echo 'ok ', $manifest->version, ' (', $manifest->channel, '), ', count($manifest->files), " files\n";
} catch (ReleaseVerificationException $e) {
    fwrite(STDERR, 'verify: ' . $e->reason . ': ' . $e->getMessage() . "\n");
    exit(1);
}
