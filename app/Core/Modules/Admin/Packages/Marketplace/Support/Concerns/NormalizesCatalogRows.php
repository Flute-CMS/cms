<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Support\Concerns;

use Flute\Core\Database\Entities\Theme;
use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Platform\ModuleEntitlements;
use Flute\Core\Theme\ThemeManager;
use Flute\Core\Update\Package\PackageRuntime;
use Throwable;

/**
 * One marketplace row in the shape the admin reads: names, links, gallery, requirements, price, and what this site already has.
 */
trait NormalizesCatalogRows
{
    /**
     * @return list<array<string, mixed>>
     */
    private function normalizeList(mixed $raw, string $kind): array
    {
        $rows = [];
        foreach (is_array($raw) ? $raw : [] as $item) {
            if (is_array($item) && $this->sanitizeSlug((string) ( $item['slug'] ?? $item['name'] ?? '' )) !== '') {
                $rows[] = $this->normalize($item, $kind);
            }
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function normalize(array $item, string $kind): array
    {
        $slug = $this->sanitizeSlug((string) ( $item['slug'] ?? $item['name'] ?? '' ));
        $name = (string) ( $item['name'] ?? $slug );
        $key = (string) ( $item['key'] ?? $name );
        $local = $kind === self::KIND_THEME ? $this->localTheme($name, $slug) : $this->localModule($key);

        $version = (string) ( $item['currentVersion'] ?? $item['version'] ?? '' );
        $needsUpdate =
            $local['installed']
            && $version !== ''
            && $local['version'] !== ''
            && version_compare($version, $local['version'], '>');

        $isPaid = $this->isPaid($item);
        $encoded = $kind === self::KIND_MODULE && ( $item['encoded'] ?? $isPaid );
        $runtime = PackageRuntime::current();
        $incompatible = $encoded && ( !$runtime->ionCube || $runtime->worker );

        $state = match (true) {
            $incompatible && $local['status'] !== 'active' => 'incompatible',
            $local['withheld'] => in_array(
                app(ModuleLicence::class)->runtimeCause([$local['key']]),
                ['php', 'damaged'],
                true,
            )
                    ? 'rebuild'
                    : 'unlicensed',
            $needsUpdate && !$incompatible => 'update',
            $local['status'] === 'active' => 'active',
            $local['installed'] => 'disabled',
            default => 'available',
        };

        $run = $kind === self::KIND_MODULE ? ModuleInstallRunner::state($slug) : ['state' => '', 'error' => ''];
        if (ModuleInstallRunner::isBusy($run['state'])) {
            $state = $run['state'] === ModuleInstallRunner::PREPARING ? 'preparing' : 'installing';
        } elseif ($run['state'] === ModuleInstallRunner::FAILED && $state !== 'active') {
            $state = 'failed';
        }

        $description = $this->categories->getLocalizedDescription((string) ( $item['description'] ?? '' ));
        $category = $kind === self::KIND_MODULE ? $this->categories->getModuleCategory($item) : '';
        $price = $item['price'] ?? null;
        $entitlement = app(ModuleEntitlements::class)->for($slug);

        return [
            'id' => $slug,
            'slug' => $slug,
            'key' => $local['key'] !== '' ? $local['key'] : $key,
            'kind' => $kind,
            'name' => $name,
            'author' => (string) (
                is_array($item['author'] ?? null) ? $item['author']['name'] ?? '' : $item['author'] ?? ''
            ),
            'community' => !empty($item['community']),
            'cover' => $this->url($item['primaryImage'] ?? $item['image'] ?? $item['images'][0] ?? null),
            'images' => $this->gallery($item),
            'description' => $description,
            'shortDescription' => $this->categories->getShortDescription((string) ( $item['description'] ?? '' )),
            'category' => $category,
            'categoryLabel' => $category !== '' ? __('admin-marketplace.categories.' . $category) : '',
            'version' => $version,
            'installedVersion' => $local['version'],
            'downloads' => (int) ( $item['downloadCount'] ?? $item['downloads'] ?? 0 ),
            'isInstalled' => $local['installed'],
            'isActive' => $local['status'] === 'active',
            'settings' => $local['status'] === 'active' ? $local['settings'] : '',
            'status' => $local['status'],
            'state' => $state,
            'stateKey' => 'admin-marketplace.state.' . $state,
            'needsUpdate' => $needsUpdate,
            'installError' => $state === 'failed' ? $run['error'] : '',
            'isPaid' => $isPaid,
            'owned' => $isPaid && $entitlement->licensed,
            'subscribed' => $isPaid && $entitlement->licensed && $entitlement->subscribed,
            'encoded' => $encoded,
            'incompatible' => $incompatible,
            'ioncubeWorker' => $incompatible && $runtime->worker,
            'installHelp' => $run['help_url'] ?? '',
            'price' => match (true) {
                !$isPaid || !is_numeric($price) || (float) $price <= 0 => '',
                is_string($item['currency'] ?? null) => number_format((float) $price, 0, '.', ' ')
                    . ' '
                    . $item['currency'],
                default => (string) $price,
            },
            'demoUrl' => $this->externalUrl($item['demoUrl'] ?? null),
            'variants' => array_values(array_filter(
                (array) ( $item['variants'] ?? $item['presets'] ?? [] ),
                'is_array',
            )),
            'marketUrl' => $this->externalUrl($item['marketUrl'] ?? null) ?: $this->marketUrl($slug),
            'initial' => mb_strtoupper(mb_substr($name !== '' ? $name : '?', 0, 1)),
        ];
    }

    /** @return array{key: string, installed: bool, status: string, version: string, settings: string, withheld: bool} */
    private function localModule(string $key): array
    {
        $none = [
            'key' => '',
            'installed' => false,
            'status' => 'available',
            'version' => '',
            'settings' => '',
            'withheld' => false,
        ];

        try {
            $info = null;
            foreach ($key === '' ? [] : $this->modules->getModules() as $module) {
                if (strcasecmp((string) $module->key, $key) === 0) {
                    $info = $module;
                    break;
                }
            }

            if ($info === null || $info->status === ModuleManager::NOTINSTALLED) {
                return $none;
            }

            return [
                'key' => $info->key,
                'installed' => true,
                'status' => (string) $info->status,
                'version' => (string) ( $info->installedVersion ?? $info->version ),
                'settings' => $info->settings,
                'withheld' => $info->licenceWithheld,
            ];
        } catch (Throwable) {
            return $none;
        }
    }

    /** @return array{key: string, installed: bool, status: string, version: string, settings: string, withheld: bool} */
    private function localTheme(string $name, string $slug): array
    {
        try {
            foreach (app(ThemeManager::class)->getAllThemes() as $theme) {
                if (
                    !$theme instanceof Theme
                    || strcasecmp($theme->key, $slug) !== 0 && strcasecmp($theme->key, $name) !== 0
                ) {
                    continue;
                }

                return [
                    'key' => $theme->key,
                    'installed' => $theme->status !== ThemeManager::NOTINSTALLED,
                    'status' => $theme->status === ThemeManager::ACTIVE ? 'active' : 'disabled',
                    'version' => $theme->version,
                    'settings' => '',
                    'withheld' => false,
                ];
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — without the local theme list the item shows as not installed.
        }

        return [
            'key' => '',
            'installed' => false,
            'status' => 'available',
            'version' => '',
            'settings' => '',
            'withheld' => false,
        ];
    }

    /**
     * Absolute, de-duplicated screenshot URLs (primary image first).
     *
     * @param array<string, mixed> $raw
     * @return list<string>
     */
    private function gallery(array $raw): array
    {
        $urls = [];
        $images = is_array($raw['images'] ?? null) ? $raw['images'] : [];

        foreach ([$raw['primaryImage'] ?? null, ...$images] as $image) {
            $url = $this->url(is_array($image) ? $image['url'] ?? null : $image);
            if ($url !== null && !in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }

        return array_slice($urls, 0, 12);
    }

    /**
     * Requirement chips ("php: >=8.2") from the API's free-form `requires`.
     *
     * @param array<string, mixed> $raw
     * @return list<string>
     */
    private function requirements(array $raw): array
    {
        $requires = $raw['requires'] ?? null;

        if (is_string($requires) && $requires !== '') {
            return [$requires];
        }

        $chips = [];
        foreach (is_array($requires) ? $requires : [] as $key => $value) {
            if (is_scalar($value)) {
                $chips[] = is_string($key) ? $key . ': ' . $value : (string) $value;
            }
        }

        return $chips;
    }

    /** Absolute https URL of a catalogue asset (relative paths live on the market host). */
    private function url(mixed $candidate): ?string
    {
        if (!is_string($candidate) || $candidate === '') {
            return null;
        }

        if (str_starts_with($candidate, 'https://') || str_starts_with($candidate, 'http://')) {
            return $candidate;
        }

        if (str_starts_with($candidate, '//')) {
            return 'https:' . $candidate;
        }

        return $this->marketBase() . '/' . ltrim($candidate, '/');
    }

    private function externalUrl(mixed $url): string
    {
        return is_string($url) && preg_match('#^https?://#i', $url) === 1 ? $url : '';
    }

    private function marketUrl(string $slug): string
    {
        $lang = in_array(app()->getLang(), ['ru', 'uk', 'bg'], true) ? 'ru' : 'en';

        return $this->marketBase() . '/' . $lang . '/market/' . rawurlencode($slug);
    }

    private function marketBase(): string
    {
        return rtrim((string) config('app.flute_market_url', 'https://flute-cms.com'), '/');
    }

    /** @param array<string, mixed> $item */
    private function isPaid(array $item): bool
    {
        foreach (['isPaid', 'paid'] as $flag) {
            if (array_key_exists($flag, $item)) {
                return (bool) $item[$flag];
            }
        }

        foreach (['isFree', 'free'] as $flag) {
            if (array_key_exists($flag, $item)) {
                return !$item[$flag];
            }
        }

        return is_numeric($item['price'] ?? null) && (float) $item['price'] > 0;
    }

    private function sanitizeSlug(string $slug): string
    {
        $slug = trim($slug);
        if ($slug === '' || mb_strlen($slug) > 128) {
            return '';
        }

        return preg_match('/^[A-Za-z0-9_.-]+$/', $slug) ? $slug : '';
    }
}
