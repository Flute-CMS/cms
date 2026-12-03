<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;

final class ModuleDocuments
{
    public const SLOT = 'page';

    public const STATE_OFF = 'off';

    public const STATE_OK = 'ok';

    public const STATE_DEGRADED = 'degraded';

    private static array $owners = [];

    public static function register(
        string $owner,
        string $mainClass,
        array $pages,
        array $bodies,
        ?ZoneRegistry $zones = null,
    ): void {
        if (!is_subclass_of($mainClass, Section::class)) {
            throw new \InvalidArgumentException("{$mainClass} is not a Section");
        }
        if (!$mainClass::meta()->system) {
            throw new \InvalidArgumentException("Main block {$mainClass} must declare system: true");
        }

        self::$owners[$owner] = [
            'class' => $mainClass,
            'pages' => array_values(array_map('strval', $pages)),
            'bodies' => array_values(array_map('strval', $bodies)),
        ];

        // A module registers in its boot(), after Sections booted: declare the zone now or Studio refuses to edit it.
        $zones ??= app(ZoneRegistry::class);

        // A module written before owners registered themselves declares only its document.
        if (!ModuleZones::has($owner)) {
            ModuleZones::register($owner, ModuleZones::fallbackLabel($owner), $zones);
        }

        $zones->register(self::key($owner), ModuleZones::label($owner), $owner);
    }

    public static function key(string $owner): string
    {
        return $owner . '.' . self::SLOT;
    }

    public static function isDocument(string $key): bool
    {
        return self::ownerOfKey($key) !== null;
    }

    public static function ownerOfKey(string $key): ?string
    {
        [$owner, $slot] = array_pad(explode('.', $key, 2), 2, '');

        return $slot === self::SLOT && isset(self::$owners[$owner]) ? $owner : null;
    }

    public static function label(string $key): string
    {
        $owner = self::ownerOfKey($key);

        return $owner === null ? '' : ModuleZones::label($owner);
    }

    public static function has(string $owner): bool
    {
        return isset(self::$owners[$owner]);
    }

    public static function mainType(string $owner): ?string
    {
        $doc = self::$owners[$owner] ?? null;

        return $doc === null ? null : $doc['class']::key();
    }

    public static function all(): array
    {
        return self::$owners;
    }

    public static function seed(string $owner): ?array
    {
        $doc = self::$owners[$owner] ?? null;

        if ($doc === null) {
            return null;
        }

        $class = $doc['class'];

        return [
            'version' => DocumentNormalizer::VERSION,
            'sections' => [
                [
                    'id' => 's_' . substr(hash('xxh64', $owner . '|' . $class::key()), 0, 8),
                    'type' => $class::key(),
                    'schemaVersion' => $class::schemaVersion(),
                    'variant' => 'default',
                    'settings' => $class::defaultSettings(),
                    'hidden' => false,
                    'system' => true,
                ],
            ],
        ];
    }

    public static function seedOf(string $key): ?array
    {
        $owner = self::ownerOfKey($key);

        return $owner === null ? null : self::seed($owner);
    }

    public static function status(string $owner, ?callable $resolve = null): array
    {
        $doc = self::$owners[$owner] ?? null;

        if ($doc === null) {
            return ['state' => self::STATE_OFF, 'replaced' => [], 'missing' => []];
        }

        $resolve ??= self::resolver();
        $replaced = self::replaced($doc['pages'], $resolve, true);

        if ($replaced === []) {
            return ['state' => self::STATE_OK, 'replaced' => [], 'missing' => []];
        }

        $missing = self::replaced($doc['bodies'], $resolve, false);

        return [
            'state' => $missing === [] ? self::STATE_OK : self::STATE_DEGRADED,
            'replaced' => $replaced,
            'missing' => $missing,
        ];
    }

    public static function enabled(string $owner, ?callable $resolve = null): bool
    {
        return self::status($owner, $resolve)['state'] === self::STATE_OK;
    }

    private static function replaced(array $views, callable $resolve, bool $wanted): array
    {
        $out = [];

        foreach ($views as $view) {
            if (( $resolve((string) $view) !== $view ) === $wanted) {
                $out[] = (string) $view;
            }
        }

        return $out;
    }

    private static function resolver(): callable
    {
        return static function (string $view): string {
            if (!function_exists('template')) {
                return $view;
            }

            try {
                return template()->resolveViewReplacement($view);
            } catch (\Throwable) {
                return $view;
            }
        };
    }
}
