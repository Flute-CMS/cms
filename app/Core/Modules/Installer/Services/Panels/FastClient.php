<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services\Panels;

use Flute\Core\Modules\Installer\Services\PanelConnect;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * FASTPANEL: the JSON API its own interface uses (no published one). Any panel user can add a database and a job; PHP modules need the admin.
 */
final class FastClient implements PanelClient
{
    private ?string $token = null;

    public function __construct(
        private readonly string $address,
        private readonly string $login,
        private readonly string $secret,
        private readonly string $php = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
        private readonly ?Client $http = null,
    ) {
    }

    public static function can(): array
    {
        return ['db', 'cron', 'ext'];
    }

    public function sites(): array
    {
        $out = [];

        foreach ($this->rows($this->call('GET', '/api/sites/simple')) as $row) {
            $out[] = [
                'id' => (string) ( $row['id'] ?? '' ),
                'name' => (string) ( $row['domain'] ?? '' ),
                'path' => (string) ( $row['index_dir'] ?? '' ),
            ];
        }

        return $out;
    }

    public function database(string $site, string $name, string $password): array
    {
        $server = 0;

        foreach ($this->rows($this->call('GET', '/api/databases/servers')) as $row) {
            if (( $row['type'] ?? '' ) === 'mysql' && ( $row['local'] ?? false )) {
                $server = (int) ( $row['id'] ?? 0 );

                break;
            }
        }

        if ($server === 0) {
            throw new PanelRefused('unknown', 'no local mysql server');
        }

        $made = $this->call('POST', '/api/databases', [
            'name' => $name,
            'server_id' => $server,
            'charset' => 'utf8mb4',
            'owner_id' => $this->owner($site),
            'user' => ['login' => $name, 'password' => $password],
        ]);
        $id = (int) ( $made['data']['id'] ?? 0 );

        // The panel answers before the database exists; it is there when its `action` clears.
        for ($i = 0; $i < 20; $i++) {
            foreach ($this->rows($this->call('GET', '/api/databases')) as $row) {
                if ((int) ( $row['id'] ?? 0 ) === $id && ( $row['action'] ?? null ) === null) {
                    return ['database' => $name, 'username' => $name, 'host' => 'localhost', 'port' => '3306'];
                }
            }

            sleep(1);
        }

        throw new PanelRefused('unknown', 'the database did not appear');
    }

    public function cron(string $site, string $command): bool
    {
        // Asked first: not every build of the panel refuses a job it already has.
        try {
            $jobs = (string) json_encode($this->call('GET', '/api/jobs'), JSON_UNESCAPED_SLASHES);

            if (str_contains($jobs, $command)) {
                return false;
            }
        } catch (PanelRefused $e) {
            if ($e->reason === 'auth') {
                throw $e;
            }
        }

        try {
            $this->call('POST', '/api/jobs', [
                // The site owner's crontab, also when an administrator sets up someone else's site.
                'owner' => $this->owner($site),
                'minute' => '*',
                'hour' => '*',
                'day_of_month' => '*',
                'month' => '*',
                'day_of_week' => '*',
                'command' => $command,
                'enabled' => true,
            ]);
        } catch (PanelRefused $e) {
            if ($e->reason === 'exists') {
                return false;
            }

            throw $e;
        }

        return true;
    }

    /** Asks for each module; the panel installs them in the background, the page re-checks. */
    public function extensions(array $names): array
    {
        $modules = [];

        foreach ($this->rows($this->call(
            'GET',
            '/api/php/modules/version/' . str_replace('.', '', $this->php),
        )) as $row) {
            $modules[(string) ( $row['name'] ?? '' )] = $row;
        }

        $left = [];

        foreach ($names as $name) {
            // The panel's own PHP builds list a module by the extension's name, the system PHP by its package.
            $module = $modules[$name] ?? $modules[PanelConnect::package($name, $this->php)] ?? null;

            if ($module === null) {
                $left[] = $name;
            } elseif (!( $module['installed'] ?? false ) && ( $module['action'] ?? null ) === null) {
                $this->call('PUT', '/api/php/modules/' . (int) $module['id'] . '/install', []);
            }
        }

        return $left;
    }

    private function owner(string $site): int
    {
        $found = $this->call('GET', '/api/sites/' . (int) $site);

        return (int) ( $found['data']['owner']['id'] ?? 0 );
    }

    /**
     * @param array<mixed> $answer
     * @return list<array<string, mixed>>
     */
    private function rows(array $answer): array
    {
        return array_values(array_filter((array) ( $answer['data'] ?? [] ), is_array(...)));
    }

    /**
     * @param array<string, mixed>|null $json
     * @return array<mixed>
     */
    private function call(string $method, string $path, ?array $json = null): array
    {
        if ($this->token === null && $path !== '/login') {
            $login = $this->call('POST', '/login', ['username' => $this->login, 'password' => $this->secret]);

            if ($login['two_factor_authorization'] ?? false) {
                throw new PanelRefused('twofa');
            }

            $this->token = (string) ( $login['token'] ?? '' );
        }

        try {
            $response = ( $this->http ?? new Client() )->request(
                $method,
                "https://{$this->address}" . $path,
                [
                    'headers' => $this->token !== null ? ['Authorization' => 'Bearer ' . $this->token] : [],
                    'verify' => false,
                    // The call stays on this machine: a redirect would carry the login elsewhere.
                    'allow_redirects' => false,
                    'http_errors' => false,
                    'timeout' => 30,
                    'connect_timeout' => 5,
                ] + ( $json !== null ? ['json' => $json] : [] ),
            );
        } catch (GuzzleException $e) {
            throw new PanelRefused('unreachable', $e::class);
        }

        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);
        $body = is_array($body) ? $body : [];

        if ($status < 300) {
            return $body;
        }

        $errors = json_encode($body['errors'] ?? '');

        throw new PanelRefused(match (true) {
            $status === 401 => 'auth',
            $status === 403 => 'rights',
            $status === 400 && str_contains((string) $errors, 'already exists') => 'exists',
            default => 'unknown',
        }, "{$method} {$path} http {$status} {$errors}");
    }
}
