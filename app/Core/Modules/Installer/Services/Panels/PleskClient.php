<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services\Panels;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Plesk REST API. Customers may create databases; scheduler and PHP extensions need the admin-only command gateway.
 * Extensions are switched per PHP version for the whole server.
 */
final class PleskClient implements PanelClient
{
    public function __construct(
        private readonly string $address,
        private readonly string $login,
        private readonly string $secret,
        private readonly string $php = PHP_VERSION,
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

        foreach ($this->call('GET', '/domains') as $row) {
            if (is_array($row) && ( $row['hosting_type'] ?? '' ) === 'virtual') {
                $out[] = [
                    'id' => (string) ( $row['name'] ?? '' ),
                    'name' => (string) ( $row['name'] ?? '' ),
                    'path' => dirname((string) ( $row['www_root'] ?? '' )),
                ];
            }
        }

        return $out;
    }

    public function database(string $site, string $name, string $password): array
    {
        $made = $this->call('POST', '/databases', [
            'name' => $name,
            'type' => 'mysql',
            'parent_domain' => ['name' => $site],
        ]);
        $id = (int) ( $made['id'] ?? 0 );

        try {
            $this->call('POST', '/dbusers', ['login' => $name, 'password' => $password, 'database_id' => $id]);
        } catch (PanelRefused $e) {
            // A database nobody can open would take the name from the next try.
            try {
                $this->call('DELETE', '/databases/' . $id);
            } catch (PanelRefused $left) {
                logs('installer')->info('The database without a user stayed in Plesk: ' . $left->getMessage());
            }

            throw $e;
        }

        foreach ($this->call('GET', '/dbservers') as $server) {
            if (is_array($server) && ( $server['id'] ?? null ) === ( $made['server_id'] ?? 0 )) {
                return [
                    'database' => $name,
                    'username' => $name,
                    'host' => (string) ( $server['host'] ?? 'localhost' ),
                    'port' => (string) ( $server['port'] ?? '3306' ),
                ];
            }
        }

        return ['database' => $name, 'username' => $name, 'host' => 'localhost', 'port' => '3306'];
    }

    /**
     * Tasks run in a chroot where an absolute PHP path does not exist, so the job is a «PHP script» kind instead.
     */
    public function cron(string $site, string $command): bool
    {
        if (preg_match('#/var/www/vhosts/[^/]+/(\S+) (\S+)$#', $command, $match) !== 1) {
            throw new PanelRefused('unknown', 'the site is not under a Plesk subscription folder');
        }

        // This site's own task, by its script: a second site of the subscription has its own `flute`.
        foreach ((array) json_decode(
            $this->cli('scheduler', '--list', '-subscription', $site, '-json'),
            true,
        ) as $task) {
            if (
                is_array($task)
                && ( $task['command'] ?? '' ) === $match[1]
                && ( $task['arguments'] ?? '' ) === $match[2]
            ) {
                return false;
            }
        }

        $this->cli(
            'scheduler',
            '--create',
            '-subscription',
            $site,
            '-type',
            'php',
            '-php',
            $this->php,
            '-command',
            $match[1],
            '-arguments',
            $match[2],
            '-schedule',
            '* * * * *',
            '-description',
            'Flute',
            '-notify',
            'ignore',
        );

        return true;
    }

    public function extensions(array $names): array
    {
        $handler = '';

        foreach ((array) json_decode($this->cli('php_handler', '--list', '-json', 'true'), true) as $row) {
            if (is_array($row) && ( $row['fullVersion'] ?? '' ) === $this->php) {
                $handler = (string) ( $row['id'] ?? '' );

                break;
            }
        }

        if ($handler === '') {
            return $names;
        }

        $left = [];

        foreach ($names as $name) {
            try {
                $this->cli('php_handler', '--extension-enable', $name, '-id', $handler);
            } catch (PanelRefused $e) {
                if ($e->reason !== 'unknown') {
                    throw $e;
                }

                $left[] = $name;
            }
        }

        return $left;
    }

    private function cli(string $command, string ...$params): string
    {
        $answer = $this->call('POST', "/cli/{$command}/call", ['params' => $params]);

        if (( $answer['code'] ?? 1 ) !== 0) {
            throw new PanelRefused('unknown', "{$command} {$params[0]} exit " . (string) ( $answer['code'] ?? '?' ));
        }

        return (string) ( $answer['stdout'] ?? '' );
    }

    /**
     * @param array<string, mixed>|null $json
     * @return array<mixed>
     */
    private function call(string $method, string $path, ?array $json = null): array
    {
        // A pasted API key is a UUID; anything else is the panel password.
        $key = preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $this->secret) === 1;

        try {
            $response = ( $this->http ?? new Client() )->request(
                $method,
                "https://{$this->address}/api/v2" . $path,
                [
                    'headers' => $key ? ['X-API-Key' => $this->secret] : [],
                    'verify' => false,
                    // The call stays on this machine: a redirect would carry the login elsewhere.
                    'allow_redirects' => false,
                    'http_errors' => false,
                    'timeout' => 60,
                    'connect_timeout' => 5,
                ]
                + ( $key ? [] : ['auth' => [$this->login, $this->secret]] )
                + ( $json !== null ? ['json' => $json] : [] ),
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

        // Plesk locks the address out after a few wrong logins: a 401 is answered, never retried.
        throw new PanelRefused(
            match (true) {
                $status === 401 => 'auth',
                $status === 403 && ( $body['code'] ?? 0 ) === 1024 => 'limit',
                $status === 403 => 'rights',
                $status === 409 => 'exists',
                default => 'unknown',
            },
            "{$method} {$path} http {$status} " . (string) ( $body['message'] ?? '' ),
        );
    }
}
