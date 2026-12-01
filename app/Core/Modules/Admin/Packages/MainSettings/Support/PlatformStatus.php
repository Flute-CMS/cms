<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Support;

use DateTimeImmutable;
use Flute\Core\Platform\AiAllowance;
use Flute\Core\Platform\ModuleEntitlements;
use Flute\Core\Platform\Security\EntitlementState;
use Flute\Core\Platform\Security\EntitlementVerifier;
use Flute\Core\Platform\Storage\PlatformInstallationStore;

/**
 * What the Flute row in Settings shows about the link to the platform.
 */
final class PlatformStatus
{
    public function __construct(
        public readonly bool $connected,
        public readonly bool $revoked,
        public readonly string $domain,
        public readonly ?string $plan,
        public readonly EntitlementState $state,
        public readonly ?DateTimeImmutable $expiresAt,
        public readonly ?DateTimeImmutable $graceUntil,
        public readonly ?DateTimeImmutable $lastSyncAt,
        public readonly ?DateTimeImmutable $nextSyncAt,
        public readonly ?string $error,
        public readonly ?AiAllowance $ai,
    ) {
    }

    public static function read(): self
    {
        $store = app(PlatformInstallationStore::class);
        $activated = $store->isActivated();
        $payload = $store->entitlements() ?? [];
        $entitlements = app(ModuleEntitlements::class);
        $plan = $payload['plan'] ?? null;

        return new self(
            connected: $activated,
            revoked: !$activated && $store->isRevoked(),
            domain: $store->canonicalDomain() ?: (string) parse_url((string) config('app.url'), PHP_URL_HOST),
            plan: is_string($plan) && $plan !== '' ? $plan : null,
            state: $entitlements->state(),
            expiresAt: EntitlementVerifier::date($payload['expires_at'] ?? null),
            graceUntil: EntitlementVerifier::date($payload['grace_until'] ?? null),
            lastSyncAt: $store->lastSyncAt(),
            nextSyncAt: $store->nextSyncAfter(),
            error: $store->lastError(),
            ai: $entitlements->ai(),
        );
    }

    /** @return ?string translation key of the last failure, null when the last sync went through */
    public function errorKey(): ?string
    {
        return match (true) {
            $this->error === null, $this->error === '', $this->revoked => null,
            str_starts_with($this->error, 'entitlements.') => 'admin-main-settings.platform.error_signature',
            $this->error === 'platform.unreachable',
            str_starts_with($this->error, 'http.5'),
                => 'admin-main-settings.platform.error_unreachable',
            $this->error === 'platform.insecure_url' => 'admin-main-settings.platform.error_insecure',
            default => 'admin-main-settings.platform.error_other',
        };
    }
}
