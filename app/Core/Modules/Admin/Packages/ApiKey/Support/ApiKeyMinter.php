<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Support;

use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * The plaintext exists for one round-trip: only its hash and last four characters are stored, and it is never logged.
 */
final class ApiKeyMinter
{
    /**
     * Generate a unique plaintext key, persist its hash onto $apiKey, and return
     * the plaintext for a one-time reveal. Does NOT save the entity itself.
     */
    public static function mintInto(ApiKey $apiKey): string
    {
        do {
            $plain = bin2hex(random_bytes(16));
        } while (ApiKey::findByPlainKey($plain) !== null);

        $apiKey->assignPlainKey($plain);

        return $plain;
    }

    /**
     * Fail-soft audit record for a key boundary change (create/regenerate). Never
     * alters the committed mutation; the key material is never included.
     *
     * @param array<string, mixed> $payload
     */
    public static function audit(string $action, ApiKey $apiKey, array $payload): void
    {
        try {
            app(AuditLogService::class)->record($action, 'api_key', $apiKey->id ?? null, $payload);
        } catch (Throwable $e) {
            logs('security')->warning($action . ' audit hook failed: ' . $e->getMessage());
        }
    }
}
