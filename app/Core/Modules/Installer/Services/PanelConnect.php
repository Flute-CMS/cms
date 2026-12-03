<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use Flute\Core\Modules\Installer\Services\Panels\FastClient;
use Flute\Core\Modules\Installer\Services\Panels\HestiaClient;
use Flute\Core\Modules\Installer\Services\Panels\PanelClient;
use Flute\Core\Modules\Installer\Services\Panels\PanelRefused;
use Flute\Core\Modules\Installer\Services\Panels\PleskClient;
use Throwable;

/**
 * With the panel's login the wizard makes the database, the scheduler job and PHP extensions; the login is never saved or logged.
 */
final class PanelConnect
{
    /** @var array<string, class-string<PanelClient>> */
    private const CLIENTS = [
        'fast' => FastClient::class,
        'hestia' => HestiaClient::class,
        'plesk' => PleskClient::class,
    ];

    private const PORTS = ['fast' => 8888, 'hestia' => 8083, 'plesk' => 8443];

    /** Extension → the name its package ends with, where the two differ. */
    private const PACKAGES = [
        'pdo_mysql' => 'mysql',
        'pdo_pgsql' => 'pgsql',
        'pdo' => 'common',
        'json' => 'common',
        'tokenizer' => 'common',
        'openssl' => 'common',
        'fileinfo' => 'common',
        'sodium' => 'common',
    ];

    /** The system package of an extension, `php8.2-intl`; the running PHP's unless another version is named. */
    public static function package(string $extension, string $php = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION): string
    {
        return "php{$php}-" . ( self::PACKAGES[$extension] ?? $extension );
    }

    /**
     * What each connectable panel does and where it usually listens.
     *
     * @return array<string, array{can: list<string>, address: string}>
     */
    public function all(): array
    {
        $out = [];

        foreach (self::CLIENTS as $key => $class) {
            $out[$key] = ['can' => $class::can(), 'address' => '127.0.0.1:' . self::PORTS[$key]];
        }

        return $out;
    }

    /**
     * @param array{address: string, login: string, secret: string, site: string} $auth
     * @param 'sites'|'site'|'ext' $what the sites to pick from, the database with the scheduler job, or PHP extensions
     * @param list<string> $extensions the ones the requirements check misses
     * @return array{ok: bool, message?: string, sites?: list<array{id: string, name: string, here: bool}>, db?: array<string, string>, cron?: bool, left?: list<string>}
     */
    public function run(string $panel, array $auth, string $what, array $extensions, string $cron): array
    {
        $class = self::CLIENTS[$panel] ?? null;
        $address = $this->address($auth['address']);

        // A site id is a domain, with the account before a slash on HestiaCP — never an option for a panel's CLI.
        if ($what === 'site' && preg_match('#^[A-Za-z0-9_][A-Za-z0-9_.\-/]{0,253}$#', $auth['site']) !== 1) {
            return ['ok' => false, 'message' => __('install.connect.err.unknown')];
        }

        if ($class === null || $auth['secret'] === '') {
            return ['ok' => false, 'message' => __('install.connect.err.auth')];
        }

        if ($address === null) {
            return ['ok' => false, 'message' => __('install.connect.err.address')];
        }

        $client = new $class($address, $auth['login'], $auth['secret']);

        try {
            if ($what === 'ext') {
                return ['ok' => true, 'left' => $client->extensions($extensions)];
            }

            if ($what === 'sites') {
                return ['ok' => true, 'sites' => $this->sites($client)];
            }

            // Letters of both cases, a digit and a sign: the strictest panel's password rule.
            $password = substr(strtr(base64_encode(random_bytes(18)), '+/', 'xy'), 0, 20) . 'aA1_';
            $db = $this->database($client, $auth['site'], $password);

            return [
                'ok' => true,
                'db' => $db + ['password' => $password],
                'cron' => $this->job($client, $auth['site'], $cron),
            ];
        } catch (PanelRefused $e) {
            logs('installer')->info("Panel «{$panel}» refused: " . $e->getMessage());

            return ['ok' => false, 'message' => __('install.connect.err.' . $e->reason)];
        } catch (Throwable $e) {
            // An answer of a shape no client expects: the class is enough to find it, the text may quote the panel.
            logs('installer')->warning("Panel «{$panel}» answered unexpectedly: " . $e::class);

            return ['ok' => false, 'message' => __('install.connect.err.unknown')];
        }
    }

    /**
     * Only loopback is ever called: the wizard is open until install, and the Host header is the visitor's to write.
     */
    private function address(string $address): ?string
    {
        if (preg_match('#^(?:https?://)?(127\.0\.0\.1|localhost):(\d{2,5})/?$#i', trim($address), $match) !== 1) {
            return null;
        }

        return (int) $match[2] <= 65535 ? "127.0.0.1:{$match[2]}" : null;
    }

    /**
     * @return list<array{id: string, name: string, here: bool}>
     * @throws PanelRefused
     */
    private function sites(PanelClient $client): array
    {
        $base = rtrim(str_replace('\\', '/', BASE_PATH), '/') . '/';
        $out = [];

        foreach ($client->sites() as $site) {
            $out[] = [
                'id' => $site['id'],
                'name' => $site['name'],
                'here' => $site['path'] !== '' && self::within($base, rtrim($site['path'], '/') . '/'),
            ];
        }

        return $out;
    }

    private static function within(string $base, string $path): bool
    {
        return str_starts_with($base, $path) || $path === $base . 'public/';
    }

    /**
     * @return array{database: string, username: string, host: string, port: string}
     * @throws PanelRefused
     */
    private function database(PanelClient $client, string $site, string $password): array
    {
        try {
            return $client->database($site, 'flute', $password);
        } catch (PanelRefused $e) {
            if ($e->reason !== 'exists') {
                throw $e;
            }
        }

        // «flute» is taken — by an earlier try or another site; the next name is this install's own.
        return $client->database($site, 'flute_' . bin2hex(random_bytes(2)), $password);
    }

    /** A job that could not be added does not undo the database: the cron step still has its guide. */
    private function job(PanelClient $client, string $site, string $cron): bool
    {
        try {
            $client->cron($site, $cron);

            return true;
        } catch (PanelRefused $e) {
            logs('installer')->info('Panel did not add the scheduler job: ' . $e->getMessage());

            return false;
        }
    }
}
