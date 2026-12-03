<?php

declare(strict_types = 1);

if ($argc !== 3) {
    fwrite(STDERR, "usage: php scripts/release/keygen.php <key-id> <secret-out-path>\n");
    exit(2);
}

[, $keyId, $secretPath] = $argv;

if (file_exists($secretPath)) {
    fwrite(STDERR, "refusing to overwrite {$secretPath}\n");
    exit(1);
}

$pair = sodium_crypto_sign_keypair();
umask(0o077);

if (file_put_contents($secretPath, base64_encode(sodium_crypto_sign_secretkey($pair)), LOCK_EX) === false) {
    fwrite(STDERR, "cannot write {$secretPath}\n");
    exit(1);
}

chmod($secretPath, 0o600);
$public = base64_encode(sodium_crypto_sign_publickey($pair));
sodium_memzero($pair);

echo $keyId, ' ', $public, "\n";
