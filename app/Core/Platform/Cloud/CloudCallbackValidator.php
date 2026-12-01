<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Cloud;

use Flute\Core\Platform\Storage\CloudCredentialStore;

final class CloudCallbackValidator
{
    private const SKEW_CACHE_PREFIX = 'platform_cloud_skew.';

    private const NONCE_CACHE_PREFIX = 'platform_cloud_nonce.';

    private const NONCE_CACHE_TTL = 600;

    private const SKEW_WINDOW = 300;

    public function validate(
        string $tenantHeader,
        string $timestamp,
        string $nonce,
        string $signature,
        string $callbackPath,
        string $rawBody,
    ): bool {
        $secrets = app(CloudCredentialStore::class)->validationSecrets();

        if (!isset($secrets[$tenantHeader])) {
            return false;
        }

        $key = CloudSigner::hmacKey($secrets[$tenantHeader]);
        if ($key === null) {
            return false;
        }

        if (abs(time() + $this->rememberedSkew() - (int) $timestamp) > self::SKEW_WINDOW) {
            return false;
        }

        $canonical =
            "s2c\n"
            . "POST\n"
            . $callbackPath
            . "\n"
            . $timestamp
            . "\n"
            . $nonce
            . "\n"
            . strtolower(bin2hex(hash('sha256', $rawBody, true)));

        $expected = strtolower(bin2hex(hash_hmac('sha256', $canonical, $key, true)));

        // A forged call must not burn the nonce of the genuine one.
        return hash_equals($expected, $signature) && $this->consumeNonce($tenantHeader, $nonce);
    }

    private function consumeNonce(string $tenant, string $nonce): bool
    {
        // Hashed: cache keys reject ':' and other reserved chars that tenant/nonce may contain.
        $key = self::NONCE_CACHE_PREFIX . hash('sha256', $tenant . "\n" . $nonce);

        try {
            if (cache()->has($key)) {
                return false;
            }

            cache()->set($key, '1', self::NONCE_CACHE_TTL);
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    private function rememberedSkew(): int
    {
        $host = (string) parse_url((string) config('platform.api_base_url'), PHP_URL_HOST);

        try {
            $skew = cache()->get(self::SKEW_CACHE_PREFIX . hash('sha256', $host));
        } catch (\Throwable) {
            return 0;
        }

        return is_numeric($skew) ? (int) $skew : 0;
    }
}
