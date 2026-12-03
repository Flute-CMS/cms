<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Integrations;

use Flute\Core\Services\DatabaseService;

/**
 * Plugin metadata for the auto-scan and picker; core ships none: installed modules register them via registerIntegration().
 *
 * @phpstan-type Plugin array{key: string, label: string, logo: ?string, games: list<string>, hint: string, popular: bool, sections: list<string>, extras: ?string, options: array<string, string|array{label: string, choices: array<string, string>}>, count: ?array{table: string, label: string}}
 */
final class IntegrationCatalog
{
    private const RESERVED_OPTIONS = [
        'driver',
        'host',
        'port',
        'user',
        'password',
        'database',
        'prefix',
        'table_name',
        'last_status',
        'last_error',
        'last_checked_at',
    ];

    /**
     * Infra sections of a SourceMod/metamod databases.cfg that never map to a
     * site integration.
     *
     * @var list<string>
     */
    private static array $ignoredSections = ['driver_default', 'default', 'storage-local', 'clientprefs'];

    /**
     * GameLink companion plugins: [group, name prefix, console setup command, label]; the setup command takes "<site url> <token>".
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private static array $linkPlugins = [
        ['CounterStrikeSharp', 'FluteCS2Connect',    'css_flute_setup', 'FluteCS2Connect'],
        ['SwiftlyS2',          'FluteCS2Connect',    'sw_flute_setup',  'FluteCS2Connect'],
        ['Metamod',            'FluteCS2Connect',    'mm_flute_setup',  'FluteCS2Connect'],
        ['SourceMod',          'flute_connect',      'sm_flute_setup',  'FluteSourceConnect'],
        ['AMX Mod X',          'flute_cs16_connect', 'flute_setup',     'FluteCS16Connect'],
        ['Plugins',            'FluteMCLink',        'flutelink setup', 'FluteMCLink'],
        ['Plugins',            'flute-minecraft',    'flutelink setup', 'FluteMCLink'],
    ];

    /** @var list<callable(ServerFiles): list<array<string, mixed>>> */
    private static array $detectors = [];

    /**
     * Seam for modules: a detector returns DB integration suggestions in the scan's shape; register it in boot().
     *
     * @param callable(ServerFiles): list<array<string, mixed>> $detector
     */
    public static function addDetector(callable $detector): void
    {
        self::$detectors[] = $detector;
    }

    /** @return list<callable(ServerFiles): list<array<string, mixed>>> */
    public static function detectors(): array
    {
        return self::$detectors;
    }

    /**
     * @param array<string, list<string>> $plugins group => names
     * @return array{plugin: string, command: string}|null
     */
    public static function linkPlugin(array $plugins): ?array
    {
        foreach (self::$linkPlugins as [$group, $prefix, $command, $label]) {
            foreach ($plugins[$group] ?? [] as $name) {
                if (stripos($name, $prefix) === 0) {
                    return ['plugin' => $label, 'command' => $command];
                }
            }
        }

        return null;
    }

    /**
     * Plugins registered for the picker, keyed by integration key, popular first; only entries declaring `games`.
     *
     * @return array<string, Plugin>
     */
    public static function plugins(): array
    {
        // ponytail: no container in the pure unit suite (scanner tests) → nothing registered.
        return self::catalog(function_exists('app') ? app(DatabaseService::class)->registeredIntegrations() : []);
    }

    /**
     * @param array<string, array<string, mixed>> $registered
     * @return array<string, Plugin>
     */
    public static function catalog(array $registered): array
    {
        $out = [];
        foreach ($registered as $key => $meta) {
            $plugin = self::normalize((string) $key, $meta);
            if ($plugin['games'] !== []) {
                $out[(string) $key] = $plugin;
            }
        }

        uasort(
            $out,
            static fn(array $a, array $b): int => [$b['popular'], $a['label']] <=> [$a['popular'], $b['label']],
        );

        return $out;
    }

    /**
     * Plugins for exactly this server's game — never another game's.
     *
     * @return array<string, Plugin>
     */
    public static function pluginsFor(string $mod): array
    {
        return array_filter(self::plugins(), static fn(array $p): bool => in_array($mod, $p['games'], true));
    }

    /**
     * Unregistered keys (auto-scan or hand-typed connections) use the key itself as the label.
     *
     * @return Plugin
     */
    public static function plugin(string $key): array
    {
        $registered = function_exists('app') ? app(DatabaseService::class)->registeredIntegrations() : [];

        return self::normalize($key, $registered[$key] ?? []);
    }

    /** @return array<string, string> key => name of every plugin an installed module reads, whatever the game */
    public static function names(): array
    {
        $out = [];
        foreach (array_keys(app(DatabaseService::class)->registeredIntegrations()) as $key) {
            $out[(string) $key] = self::plugin((string) $key)['label'];
        }

        return $out;
    }

    /**
     * @param array<string, array<string, mixed>>|null $plugins {@see catalog()}; null = {@see plugins()}
     * @return array{integration: string, title: string, extras?: string}|null
     */
    public static function section(string $name, ?array $plugins = null): ?array
    {
        $name = strtolower(trim($name));
        foreach ($plugins ?? self::plugins() as $plugin) {
            if (in_array($name, $plugin['sections'], true)) {
                $found = ['integration' => (string) $plugin['key'], 'title' => (string) $plugin['label']];

                return is_string($plugin['extras']) ? $found + ['extras' => $plugin['extras']] : $found;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $meta
     * @return Plugin
     */
    private static function normalize(string $key, array $meta): array
    {
        $label = (string) ( $meta['label'] ?? '' );
        $count = $meta['count'] ?? null;
        $logo = is_string($meta['logo'] ?? null) ? trim($meta['logo']) : '';

        return [
            'key' => $key,
            // A plugin's name is shown as is; a descriptive label comes as a translation key.
            'label' => match (true) {
                $label === '' => $key,
                preg_match('/^[a-z0-9_-]+(\.[a-z0-9_-]+)+$/', $label) === 1 && function_exists('__') => (string) __(
                    $label,
                ),
                default => $label,
            },
            'logo' => $logo !== '' ? $logo : null,
            'games' => array_values(array_map('strval', (array) ( $meta['games'] ?? [] ))),
            'hint' => (string) ( $meta['hint'] ?? '' ),
            'popular' => (bool) ( $meta['popular'] ?? false ),
            'sections' => array_values(array_map(
                static fn(mixed $s): string => strtolower((string) $s),
                (array) ( $meta['sections'] ?? [] ),
            )),
            'extras' => is_string($meta['extras'] ?? null) ? $meta['extras'] : null,
            'options' => array_filter(
                is_array($meta['options'] ?? null) ? $meta['options'] : [],
                static fn(mixed $label, mixed $name): bool => (
                    ( is_string($label) || is_array($label) && isset($label['label'], $label['choices']) )
                    && is_string($name)
                    && preg_match('/^[a-z][a-z0-9_]{0,31}$/', $name) === 1
                    // The connection's own keys are not a plugin's to name.
                    && !in_array($name, self::RESERVED_OPTIONS, true)
                ),
                ARRAY_FILTER_USE_BOTH,
            ),
            'count' => is_array($count) && isset($count['table'], $count['label'])
                ? ['table' => (string) $count['table'], 'label' => (string) $count['label']]
                : null,
        ];
    }

    public static function isIgnoredSection(string $name): bool
    {
        return in_array(strtolower(trim($name)), self::$ignoredSections, true);
    }
}
