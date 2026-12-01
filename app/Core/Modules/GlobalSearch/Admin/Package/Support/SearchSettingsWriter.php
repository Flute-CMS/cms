<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\Admin\Package\Support;

use Flute\Core\Modules\GlobalSearch\Services\SearchRegistry;

/**
 * Single writer for `config/search.php`.
 *
 * Both admin actions (module switches, per-provider toggle) go through here so a
 * partial update can never drop the other half of the file: whatever the caller
 * does not pass is re-read from the current config, and the provider map is
 * always rebuilt from the registry (a provider that disappeared stops being
 * persisted, a new one defaults to enabled).
 */
final class SearchSettingsWriter
{
    /**
     * @param array<string, mixed> $changes
     */
    public function save(array $changes): void
    {
        $config = [
            'enabled' => $this->bool($changes['enabled'] ?? config('search.enabled', true)),
            'only_authenticated' => $this->bool(
                $changes['only_authenticated'] ?? config('search.only_authenticated', true),
            ),
            'display_mode' => (string) ( $changes['display_mode'] ?? config('search.display_mode', 'modal') ),
            'min_length' => (int) ( $changes['min_length'] ?? config('search.min_length', 2) ),
            'limit' => (int) ( $changes['limit'] ?? config('search.limit', 20) ),
            'providers' => $this->providers(is_array($changes['providers'] ?? null) ? $changes['providers'] : null),
        ];

        // Key by key: keys this writer does not own (`thumbnails`) stay in config/search.php.
        foreach ($config as $key => $value) {
            config()->set('search.' . $key, $value);
        }

        config()->saveOne('search');
    }

    /**
     * @param  array<string, mixed>|null $overrides
     * @return array<string, bool>
     */
    private function providers(?array $overrides): array
    {
        $current = (array) config('search.providers', []);

        $providers = [];
        foreach (app(SearchRegistry::class)->all() as $provider) {
            $key = $provider->getKey();

            $providers[$key] = array_key_exists($key, $overrides ?? [])
                ? $this->bool($overrides[$key])
                : $this->bool($current[$key] ?? true);
        }

        return $providers;
    }

    private function bool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
