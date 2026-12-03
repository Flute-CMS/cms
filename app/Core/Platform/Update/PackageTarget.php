<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Update;

use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\SystemHealth\Checks\DomainCheck;
use Flute\Core\Update\Package\IonCubePaths;
use Flute\Core\Update\Package\PackageRuntime;

/** Whether an encoded package on disk still fits this installation, server and domain. */
enum PackageTarget: string
{
    case Fresh = 'fresh';
    case Stale = 'stale';

    /** The platform moved the site to another domain, `app.url` still names the old one: a new package would not run yet. */
    case Waiting = 'waiting';

    /**
     * @param mixed $marker the decoded `.flute-ioncube`; the legacy `1` names no target
     * @param PackageRuntime|null $web the runtime of a web request; from cron the CLI's PHP says nothing about the site's
     */
    public static function of(
        mixed $marker,
        string $installation,
        string $canonical,
        string $host,
        ?PackageRuntime $web,
    ): self {
        $canonical = DomainCheck::normalize($canonical);
        $built = is_array($marker) ? DomainCheck::normalize((string) ( $marker['domain'] ?? '' )) : '';

        // Packages carry the platform's domain: downloaded while app.url is elsewhere, they would refuse to run.
        if ($canonical === '' || !DomainCheck::covers($canonical, $host)) {
            return $built !== '' && $built !== $canonical && DomainCheck::covers($built, $host)
                ? self::Waiting
                : self::Fresh;
        }

        if (!is_array($marker)) {
            return $web === null ? self::Fresh : self::Stale;
        }

        return match (true) {
            isset($marker['damaged']),
            ( $marker['installation'] ?? null ) !== $installation,
            $built !== $canonical,
            $web !== null
                && ( ( $marker['php'] ?? null ) !== $web->php || ( $marker['ts'] ?? null ) !== $web->threadSafety ),
                => self::Stale,
            default => self::Fresh,
        };
    }

    /**
     * Why $runtime cannot run the package at all: no Loader, files that ended a request, or built for another PHP.
     *
     * @return 'ioncube'|'damaged'|'php'|null
     */
    public static function unfit(mixed $marker, PackageRuntime $runtime): ?string
    {
        return match (true) {
            !$runtime->ionCube => 'ioncube',
            is_array($marker) && isset($marker['damaged']) => 'damaged',
            is_array($marker)
                && (
                    ( $marker['php'] ?? null ) !== $runtime->php
                    || ( $marker['ts'] ?? null ) !== $runtime->threadSafety
                )
                => 'php',
            default => null,
        };
    }

    /**
     * The package carries an older licence check than the platform builds now: it still runs, cron replaces it.
     *
     * @param int $guard the revision the platform names in the grant, 0 when it names none
     */
    public static function behind(mixed $marker, int $guard): bool
    {
        $built = is_array($marker) && is_int($marker['guard'] ?? null) ? $marker['guard'] : 0;

        return $built < $guard;
    }

    /** @return array{installation: string, domain: string, php: string, ts: string, guard?: int} */
    public static function marker(
        string $installation,
        string $canonical,
        PackageRuntime $runtime,
        int $guard = 0,
    ): array {
        return (
            [
                'installation' => $installation,
                'domain' => DomainCheck::normalize($canonical),
                'php' => $runtime->php,
                'ts' => $runtime->threadSafety,
            ] + ( $guard > 0 ? ['guard' => $guard] : [] )
        );
    }

    /** @return array<string, array{state: self, marker: mixed}> by module directory */
    public static function scan(?PackageRuntime $web): array
    {
        $store = app(PlatformInstallationStore::class);
        $installation = (string) $store->installationId();
        $canonical = (string) $store->canonicalDomain();
        $host = DomainCheck::siteHost();

        $packages = [];
        foreach (IonCubePaths::encodedDirectories(path('app/Modules')) as $directory) {
            $file = $directory . '/' . PackageRuntime::IONCUBE_MARKER;
            // A 1.x module encoded with lic.txt never came from the platform: nothing to download it from.
            if (!is_file($file)) {
                continue;
            }
            $marker = json_decode((string) @file_get_contents($file), true);
            $packages[$directory] = [
                'state' => self::of($marker, $installation, $canonical, $host, $web),
                'marker' => $marker,
            ];
        }

        return $packages;
    }
}
