<?php

declare(strict_types = 1);

use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Security\ReleaseSignature;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if ($argc !== 2) {
    fwrite(STDERR, "usage: FLUTE_RELEASE_KEY_ID=<kid> FLUTE_RELEASE_SIGNING_KEY_FILE=<path> php scripts/release/sign.php <zip>\n");
    exit(2);
}

$zipPath = $argv[1];

try {
    $keyId = (string) getenv('FLUTE_RELEASE_KEY_ID');
    $keyFile = (string) getenv('FLUTE_RELEASE_SIGNING_KEY_FILE');
    $secret = $keyFile !== '' ? trim((string) @file_get_contents($keyFile)) : (string) getenv('FLUTE_RELEASE_SIGNING_KEY');
    if ($keyId === '' || $secret === '') {
        throw new RuntimeException('set FLUTE_RELEASE_KEY_ID and FLUTE_RELEASE_SIGNING_KEY_FILE (or FLUTE_RELEASE_SIGNING_KEY)');
    }

    $rawSecret = base64_decode($secret, true);
    if ($rawSecret === false || strlen($rawSecret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        throw new RuntimeException('the signing key is not a base64 ed25519 secret key');
    }

    $public = base64_encode(sodium_crypto_sign_publickey_from_secretkey($rawSecret));
    sodium_memzero($rawSecret);
    $compiled = ( new ReleaseKeys() )->forSlug($keyId, ReleaseSignature::CORE_SLUG);
    if ($compiled === null) {
        fwrite(STDERR, "sign: {$keyId} is not a core key compiled into this engine; sites will refuse this signature\n");
    } elseif (!hash_equals($compiled, $public)) {
        throw new RuntimeException("the signing key does not match the compiled public key of {$keyId}");
    }

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
        throw new RuntimeException("cannot open {$zipPath}");
    }
    $json = $zip->getFromName(ReleaseManifest::FILE);
    $zip->close();
    if ($json === false) {
        throw new RuntimeException('the archive has no ' . ReleaseManifest::FILE);
    }

    $manifest = ReleaseManifest::fromJson($json);
    $sha256 = (string) hash_file('sha256', $zipPath);
    $size = (int) filesize($zipPath);
    $canonical = ReleaseSignature::canonical(
        ReleaseSignature::CORE_SLUG,
        $manifest->version,
        $manifest->channel,
        $sha256,
        $size,
        $manifest->sha256(),
    );

    $sidecar = [
        'format' => 2,
        'slug' => ReleaseSignature::CORE_SLUG,
        'version' => $manifest->version,
        'channel' => $manifest->channel,
        'sha256' => $sha256,
        'size' => $size,
        'manifest_sha256' => $manifest->sha256(),
        'signing_key_id' => $keyId,
        'signature' => ReleaseSignature::sign($canonical, $secret),
    ];

    $out = $zipPath . '.sig.json';
    if (file_put_contents($out, json_encode($sidecar, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") === false) {
        throw new RuntimeException("cannot write {$out}");
    }

    echo 'signed ', $manifest->version, ' (', $manifest->channel, ') with ', $keyId, ' -> ', $out, "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'sign: ' . $e->getMessage() . "\n");
    exit(1);
}
