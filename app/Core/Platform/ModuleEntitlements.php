<?php

declare(strict_types = 1);

namespace Flute\Core\Platform;

use DateTimeImmutable;
use Flute\Core\Platform\Security\EntitlementState;
use Flute\Core\Platform\Security\EntitlementVerifier;
use Flute\Core\Platform\Storage\PlatformInstallationStore;

/**
 * Answered from the last signed platform answer, never a live request. Past its `expires_at` the answer
 * stands (`stale`) until `grace_until`; after that nothing is licensed. Nothing is ever deleted.
 */
final class ModuleEntitlements
{
    public function __construct(
        private readonly PlatformInstallationStore $store,
    ) {
    }

    public function for(string $module): ModuleEntitlement
    {
        if (!$this->store->isActivated()) {
            return new ModuleEntitlement();
        }

        return self::resolve($this->store->entitlements() ?? [], $module, new DateTimeImmutable());
    }

    public function state(): EntitlementState
    {
        if (!$this->store->isActivated()) {
            return EntitlementState::None;
        }

        return EntitlementVerifier::state($this->store->entitlements() ?? [], new DateTimeImmutable());
    }

    /** The AI budget of the last signed answer; null when not connected, past grace or without a budget. */
    public function ai(): ?AiAllowance
    {
        $entitlements = $this->store->isActivated() ? $this->store->entitlements() ?? [] : [];
        $state = EntitlementVerifier::state($entitlements, new DateTimeImmutable());
        $ai = $entitlements['ai'] ?? null;

        return (
            $state === EntitlementState::Active || $state === EntitlementState::Grace
                ? ( is_array($ai) ? AiAllowance::fromPayload($ai) : null )
                : null
        );
    }

    public function has(string $module, string $feature): bool
    {
        return $this->for($module)->has($feature);
    }

    public function limit(string $module, string $key): ?int
    {
        return $this->for($module)->limit($key);
    }

    /**
     * Reads one module out of a verified payload: its row in `modules[]` (or the older `items[]`)
     * and its own block (`example: {features, limits, period_ends_at}`).
     *
     * @param array<array-key, mixed> $entitlements
     */
    public static function resolve(array $entitlements, string $module, DateTimeImmutable $now): ModuleEntitlement
    {
        $state = EntitlementVerifier::state($entitlements, $now);
        if ($state === EntitlementState::None || $state === EntitlementState::Expired) {
            return new ModuleEntitlement(stale: $state === EntitlementState::Expired);
        }

        $key = strtolower($module);
        $item = [];
        $rows = [
            ...( is_array($entitlements['modules'] ?? null) ? $entitlements['modules'] : [] ),
            ...( is_array($entitlements['items'] ?? null) ? $entitlements['items'] : [] ),
        ];
        foreach ($rows as $row) {
            $slug = is_array($row) ? $row['product_slug'] ?? $row['slug'] ?? null : null;
            if (is_string($slug) && strtolower($slug) === $key) {
                $item = $row;

                break;
            }
        }

        $block = [];
        foreach ($entitlements as $name => $value) {
            if (
                is_string($name)
                && !in_array($name, ['items', 'modules', 'ai', 'platform_keys'], true)
                && strtolower($name) === $key
                && is_array($value)
            ) {
                $block = $value;
            }
        }

        $until = EntitlementVerifier::date($block['period_ends_at'] ?? $item['expires_at'] ?? null);
        $active = $block !== [] || $item !== [] && ( $item['status'] ?? 'active' ) === 'active';

        return new ModuleEntitlement(
            licensed: $active && ( $until === null || $until > $now ),
            until: $until,
            features: array_values(array_filter(
                (array) ( $block['features'] ?? $item['features'] ?? [] ),
                'is_string',
            )),
            limits: array_map(
                intval(...),
                array_filter(
                    (array) ( $block['limits'] ?? $item['limits'] ?? [] ),
                    static fn(mixed $value, mixed $name): bool => is_string($name) && is_numeric($value),
                    ARRAY_FILTER_USE_BOTH,
                ),
            ),
            stale: $state === EntitlementState::Grace,
            subscribed: ( $item['source'] ?? 'purchase' ) !== 'purchase',
        );
    }
}
