<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Platform\Update\InstallationGrantCache;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;
use Flute\Core\Update\Package\IonCubePaths;

final class DomainCheck implements HealthProbe
{
    public function __construct(
        private readonly PlatformInstallationStore $installation,
    ) {
    }

    public function key(): string
    {
        return 'platform.domain';
    }

    public function check(): HealthResult
    {
        $domain = self::normalize((string) $this->installation->canonicalDomain());
        if ($this->installation->status() !== 'active' || $domain === '') {
            return HealthResult::ok('not connected', ['reason' => 'idle']);
        }

        $host = self::siteHost();
        if (self::covers($domain, $host)) {
            return HealthResult::ok('', ['reason' => 'ok', 'host' => $host]);
        }

        $until = $this->moveDeadline($host);
        if ($until !== null) {
            return HealthResult::warn('the platform moved the site to another domain', [
                'reason' => 'moved',
                'host' => $host,
                'domain' => $domain,
                'until' => $until,
                'date' => carbon($until)->translatedFormat('j F, H:i'),
                'url' => '/admin/main-settings',
                'url_label' => 'settings',
            ]);
        }

        $details = [
            'reason' => 'mismatch',
            'host' => $host,
            'domain' => $domain,
            'url' => rtrim((string) config('platform.cabinet_url'), '/') . '/sites',
        ];
        $message = 'the app.url host is outside the licensed domain';

        // Encoded modules refuse to run off the licensed domain; free ones do not care.
        return IonCubePaths::encodedDirectories(path('app/Modules')) === []
            ? HealthResult::warn($message, $details)
            : HealthResult::fail($message, $details);
    }

    /**
     * The grant on disk still licenses this host while the platform names another domain: the owner changed
     * the domain in the cabinet and the old packages keep working until the grant runs out.
     */
    private function moveDeadline(string $host): ?int
    {
        $token = $this->installation->installationToken();
        $grant = $token === null
            ? null
            : InstallationGrantCache::read(storage_path(InstallationGrantCache::DIRECTORY), $token);
        $licensed = self::normalize((string) ( $grant['domain'] ?? '' ));

        return $licensed !== '' && self::covers($licensed, $host) && $grant['grace_until'] > time()
            ? $grant['grace_until']
            : null;
    }

    /** Host of `app.url` the way a module package compares it. */
    public static function siteHost(): string
    {
        return self::normalize((string) config('app.url', ''));
    }

    /** Lower case, no scheme, port, trailing dot or `www.`: the platform may keep `localhost:8088`, a package never sees the port. */
    public static function normalize(string $domain): string
    {
        $host = parse_url(str_contains($domain, '://') ? $domain : 'https://' . $domain, PHP_URL_HOST);

        return is_string($host) ? (string) preg_replace('/^www\./', '', rtrim(strtolower($host), '.')) : '';
    }

    /** Subdomains of a licensed name pass, except under `localhost` or an IP. */
    public static function covers(string $domain, string $host): bool
    {
        return (
            $host === $domain
            || $domain !== 'localhost'
            && filter_var($domain, FILTER_VALIDATE_IP) === false
            && str_ends_with($host, '.' . $domain)
        );
    }
}
