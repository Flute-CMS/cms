<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Closure;
use Composer\Autoload\ClassLoader;
use DateTimeImmutable;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Platform\ModuleEntitlements;
use Flute\Core\Platform\Security\EntitlementState;
use Flute\Core\Platform\Security\EntitlementVerifier;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Platform\Update\InstallationGrantCache;
use Flute\Core\Platform\Update\PackageTarget;
use Flute\Core\Runtime\WorkerRuntime;
use Flute\Core\Update\Package\IonCubePaths;
use Flute\Core\Update\Package\PackageRuntime;
use Throwable;

/**
 * Which encoded modules this installation may run: the same answer the guard compiled into their files gives,
 * asked before any of those files loads, so a module without a licence is left off instead of throwing.
 */
final class ModuleLicence
{
    private const SEEN = 'modules.licence.withheld';

    private const ERROR = 'FLUTE_LICENSE_ERROR ';

    /** Folders the marketplace leaves unencoded: the core reads entities, contracts and texts of any module. */
    private const PLAIN = ['contracts', 'entities', 'config', 'lang'];

    /**
     * @param iterable<string> $keys module keys to check
     * @return list<string> the encoded ones among them whose files would refuse to load
     */
    public function withheld(iterable $keys): array
    {
        $encoded = self::encoded($keys);
        if ($encoded === []) {
            return [];
        }

        $packages = IonCubePaths::markers(path('app/Modules'));
        [$grant, $entitlements] = $this->licences();
        $host = self::host(config('app.url', ''));
        $now = new DateTimeImmutable();

        return array_values(array_filter(
            $encoded,
            static fn(string $key): bool => (
                self::unfit($key, $packages) !== null
                || !self::allows($grant, $entitlements, $key, $host, $now)
            ),
        ));
    }

    /**
     * Why this PHP cannot run the files of an encoded module at all; one included anyway ends the whole request.
     *
     * @param iterable<string> $keys
     * @return 'ioncube'|'damaged'|'php'|null
     */
    public function runtimeCause(iterable $keys): ?string
    {
        $packages = IonCubePaths::markers(path('app/Modules'));
        foreach (self::encoded($keys) as $key) {
            $cause = self::unfit($key, $packages);
            if ($cause !== null) {
                return $cause;
            }
        }

        return null;
    }

    /**
     * The platform licenses one of these encoded modules while the cached grant does not list it yet:
     * a fresh grant turns it on.
     *
     * @param iterable<string> $keys
     */
    public function awaitsGrant(iterable $keys): bool
    {
        $encoded = self::encoded($keys);
        if ($encoded === []) {
            return false;
        }

        [$grant, $entitlements] = $this->licences();
        $now = new DateTimeImmutable();

        foreach ($encoded as $key) {
            if (
                ( $grant['modules'][strtolower($key)] ?? null ) !== true
                && self::isCurrent($entitlements, $now)
                && ModuleEntitlements::resolve($entitlements, $key, $now)->licensed
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mirrors every refusal of the encoded guard that can be told without its key: no grant, one past its grace,
     * another domain, the module missing from it. A current platform answer that no longer licenses the module
     * withholds it too, ahead of the grant's next refresh.
     *
     * @param array<array-key, mixed>|null $grant the cached grant payload
     * @param array<array-key, mixed> $entitlements the stored platform answer
     */
    public static function allows(
        ?array $grant,
        array $entitlements,
        string $key,
        string $host,
        DateTimeImmutable $now,
    ): bool {
        if (
            $grant === null
            || !is_int($grant['grace_until'] ?? null)
            || $grant['grace_until'] <= $now->getTimestamp()
            || ( $grant['modules'][strtolower($key)] ?? null ) !== true
            || !self::coversHost(is_string($grant['domain'] ?? null) ? $grant['domain'] : '', $host)
        ) {
            return false;
        }

        return (
            !self::isCurrent($entitlements, $now) || ModuleEntitlements::resolve($entitlements, $key, $now)->licensed
        );
    }

    /**
     * A class of a withheld module that must not load: everything but the folders the marketplace never encodes.
     *
     * @param array<string> $withheld
     */
    public static function blocks(string $class, array $withheld): bool
    {
        $parts = explode('\\', ltrim($class, '\\'));
        if (
            count($parts) < 4
            || $parts[0] !== 'Flute'
            || $parts[1] !== 'Modules'
            || !in_array($parts[2], $withheld, true)
        ) {
            return false;
        }

        foreach (array_slice($parts, 3, -1) as $folder) {
            if (in_array(strtolower($folder), self::PLAIN, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Keeps $loader from including a class {@see blocks()} names: `class_exists()` answers false and a cached
     * object of such a class unserializes incomplete, where its guard would have thrown.
     *
     * @param Closure(): list<string> $withheld read on every lookup, so a refreshed list applies at once
     */
    public static function gate(ClassLoader $loader, Closure $withheld): Closure
    {
        $gate = static function (string $class) use ($loader, $withheld): void {
            if (self::blocks($class, $withheld())) {
                // An empty path is a class-map hit that the loader never includes.
                $loader->addClassMap([$class => '']);
            }
        };
        spl_autoload_register($gate, prepend: true);

        return $gate;
    }

    public static function isLicenceError(Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if (str_starts_with($current->getMessage(), self::ERROR)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stores what was decided; when it differs from what the last process decided, the stored anonymous pages
     * and the running workers still show the old set of modules.
     *
     * @param list<string> $withheld
     */
    public function remember(array $withheld): void
    {
        sort($withheld);
        $seen = implode(',', $withheld);
        // Cron may run another PHP than the site: each remembers its own answer, or the two would keep undoing it.
        $memory = self::SEEN . '.' . PHP_VERSION_ID . ( PackageRuntime::loaderLoaded() ? '' : '.bare' );

        try {
            $previous = cache()->get($memory);
            if ($previous === $seen) {
                return;
            }
            cache()->set($memory, $seen);
            logs('modules')->info('Modules left off without a licence: ' . ( $seen === '' ? 'none' : $seen ));
        } catch (Throwable $e) {
            logs('modules')->warning('Module licence state not stored: ' . $e->getMessage());

            return;
        }

        if (is_string($previous)) {
            self::announce();
        }
    }

    /** Restarts whoever booted with the old set of modules: the stored pages, the workers. */
    public static function announce(): void
    {
        PageCacheStore::flush();
        WorkerRuntime::restartAll();
    }

    /**
     * Set when the cached grant is for another domain than app.url, which turns every encoded module off whatever
     * the plan. `moving`: app.url already sits on the platform's domain and a grant for it is on its way.
     *
     * @param array<array-key, mixed>|null $grant
     * @return array{moving: bool, domain: string, host: string}|null
     */
    public static function domainCause(?array $grant, string $canonical, string $host): ?array
    {
        $licensed = is_string($grant['domain'] ?? null) ? $grant['domain'] : '';
        if ($licensed === '' || self::coversHost($licensed, $host)) {
            return null;
        }
        $canonical = self::host($canonical);

        return [
            'moving' => self::coversHost($canonical, $host),
            'domain' => $canonical !== '' ? $canonical : self::host($licensed),
            'host' => $host,
        ];
    }

    /** @return array{moving: bool, domain: string, host: string}|null */
    public function offDomain(): ?array
    {
        [$grant] = $this->licences();

        return self::domainCause(
            $grant,
            (string) ( new PlatformInstallationStore() )->canonicalDomain(),
            self::host(config('app.url', '')),
        );
    }

    /** The site's plan in the cabinet, where a lapsed trial or subscription is paid for. */
    public function renewUrl(): string
    {
        $cabinet = rtrim((string) config('platform.cabinet_url', ''), '/');
        $entitlements = ( new PlatformInstallationStore() )->entitlements() ?? [];
        $site = $entitlements['site_public_id'] ?? null;
        if (is_string($site) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $site) === 1) {
            return $cabinet . '/sites/' . $site . '?tab=plan';
        }

        $plan = $entitlements['ai']['plan_url'] ?? null;

        return is_string($plan) && str_starts_with($plan, $cabinet . '/') ? $plan : $cabinet;
    }

    /**
     * @param array<string, ?string> $packages
     * @return 'ioncube'|'damaged'|'php'|null
     */
    private static function unfit(string $key, array $packages): ?string
    {
        $marker = $packages[$key] ?? null;

        return PackageTarget::unfit($marker === null ? null : json_decode($marker, true), PackageRuntime::current());
    }

    /**
     * @param iterable<string> $keys
     * @return list<string>
     */
    private static function encoded(iterable $keys): array
    {
        $encoded = [];
        $packages = IonCubePaths::markers(path('app/Modules'));
        foreach ($keys as $key) {
            if (array_key_exists($key, $packages)) {
                $encoded[] = $key;
            }
        }

        return $encoded;
    }

    /** @return array{0: array<array-key, mixed>|null, 1: array<array-key, mixed>} */
    private function licences(): array
    {
        // A fresh store each time: a resident worker's shared one keeps the row it read at boot.
        $store = new PlatformInstallationStore();
        $token = $store->installationToken();

        return [
            $token === null
                ? null
                : InstallationGrantCache::read(storage_path(InstallationGrantCache::DIRECTORY), $token),
            $store->isActivated() ? $store->entitlements() ?? [] : [],
        ];
    }

    /** @param array<array-key, mixed> $entitlements */
    private static function isCurrent(array $entitlements, DateTimeImmutable $now): bool
    {
        $state = EntitlementVerifier::state($entitlements, $now);

        return $state === EntitlementState::Active || $state === EntitlementState::Grace;
    }

    private static function host(mixed $site): string
    {
        if (!is_string($site) || strlen($site) > 2048) {
            return '';
        }
        $host = parse_url(str_contains($site, '://') ? $site : 'https://' . $site, PHP_URL_HOST);

        return is_string($host) ? (string) preg_replace('/^www\./', '', rtrim(strtolower($host), '.')) : '';
    }

    private static function coversHost(string $domain, string $host): bool
    {
        return (
            $domain !== ''
            && (
                $host === $domain
                || $domain !== 'localhost'
                && filter_var($domain, FILTER_VALIDATE_IP) === false
                && str_ends_with($host, '.' . $domain)
            )
        );
    }
}
