<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Services;

use Flute\Core\Platform\Storage\PlatformInstallationStore;

final class EntitlementsService
{
    private PlatformInstallationStore $store;

    public function __construct()
    {
        $this->store = app(PlatformInstallationStore::class);
    }

    public function items(): array
    {
        $entitlements = $this->store->entitlements();

        return [
            ...( is_array($entitlements['modules'] ?? null) ? $entitlements['modules'] : [] ),
            ...( is_array($entitlements['items'] ?? null) ? $entitlements['items'] : [] ),
        ];
    }

    public function item(string $slug): ?array
    {
        foreach ($this->items() as $item) {
            if (!is_array($item)) {
                continue;
            }

            $itemSlug = $item['product_slug'] ?? $item['slug'] ?? null;
            if ($itemSlug === $slug) {
                return $item;
            }
        }

        return null;
    }

    public function statusOf(string $slug): ?string
    {
        $item = $this->item($slug);
        if ($item === null) {
            return null;
        }

        $status = $item['status'] ?? 'active';

        return is_string($status) ? $status : null;
    }

    public function updatesUntil(string $slug): ?\DateTimeImmutable
    {
        $item = $this->item($slug);
        if ($item === null) {
            return null;
        }

        return $this->parseTime($item['updates_until'] ?? null);
    }

    public function isUpdatesExpired(string $slug): bool
    {
        $updatesUntil = $this->updatesUntil($slug);
        if ($updatesUntil === null) {
            return false;
        }

        $serverTime = $this->serverTime();
        if ($serverTime === null) {
            return false;
        }

        return $updatesUntil < $serverTime;
    }

    public function serverTime(): ?\DateTimeImmutable
    {
        return $this->store->serverTime();
    }

    public function aiPlan(): ?array
    {
        $entitlements = $this->store->entitlements();
        $ai = $entitlements['ai'] ?? null;

        return is_array($ai) ? $ai : null;
    }

    private function parseTime(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
