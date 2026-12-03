<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services\Panels;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * HestiaCP: the `v-*` commands over its API; only the server administrator's key covers databases and cron.
 * Extensions are system packages there, not a panel switch.
 */
final class HestiaClient implements PanelClient
{
    private const REASONS = [4 => 'exists', 8 => 'limit', 9 => 'auth', 10 => 'hestia_blocked', 11 => 'hestia_off'];

    public function __construct(
        private readonly string $address,
        private readonly string $login,
        private readonly string $secret,
        private readonly ?Client $http = null,
    ) {
    }

    public static function can(): array
    {
        return ['db', 'cron'];
    }

    /** A site's id is `account/domain`: the panel keeps databases and jobs per account. */
    public function sites(): array
    {
        $out = [];

        foreach (array_keys($this->listed('v-list-users')) as $user) {
            foreach (array_keys($this->listed('v-list-web-domains', (string) $user)) as $domain) {
                $out[] = [
                    'id' => "{$user}/{$domain}",
                    'name' => (string) $domain,
                    'path' => "/home/{$user}/web/{$domain}",
                ];
            }
        }

        return $out;
    }

    public function database(string $site, string $name, string $password): array
    {
        $account = self::account($site);
        $this->run('v-add-database', $account, $name, $name, $password, 'mysql', 'localhost', 'utf8mb4');

        // The panel puts the account in front of both names itself.
        return [
            'database' => "{$account}_{$name}",
            'username' => "{$account}_{$name}",
            'host' => 'localhost',
            'port' => '3306',
        ];
    }

    public function cron(string $site, string $command): bool
    {
        $account = self::account($site);

        foreach ($this->listed('v-list-cron-jobs', $account) as $job) {
            if (is_array($job) && str_contains((string) ( $job['CMD'] ?? '' ), $command)) {
                return false;
            }
        }

        $this->run('v-add-cron-job', $account, '*', '*', '*', '*', '*', $command . ' >/dev/null 2>&1');

        return true;
    }

    public function extensions(array $names): array
    {
        return $names;
    }

    private static function account(string $site): string
    {
        return explode('/', $site)[0];
    }

    /** @return array<mixed> */
    private function listed(string $command, string ...$args): array
    {
        $body = $this->call(false, $command, ...[...$args, 'json']);
        $rows = json_decode($body, true);

        // An error told in words with a 200 is not an empty list.
        if (!is_array($rows) && trim($body) !== '') {
            throw new PanelRefused('unknown', "{$command} answered without a list");
        }

        return is_array($rows) ? $rows : [];
    }

    private function run(string $command, string ...$args): void
    {
        $code = trim($this->call(true, $command, ...$args));

        if ($code !== '0') {
            throw new PanelRefused(
                ctype_digit($code) ? self::REASONS[(int) $code] ?? 'unknown' : 'unknown',
                "{$command} exit " . ( ctype_digit($code) ? $code : 'not a code' ),
            );
        }
    }

    /** @param bool $code answer with the command's exit code instead of its output */
    private function call(bool $code, string $command, string ...$args): string
    {
        // A pasted access key is `id:secret`; anything else is the administrator's password.
        $form = preg_match('/^[A-Za-z0-9]{20}:[A-Za-z0-9]{40}$/', $this->secret) === 1
            ? ['hash' => $this->secret]
            : ['user' => $this->login, 'password' => $this->secret];
        $form += ['returncode' => $code ? 'yes' : 'no', 'cmd' => $command];

        foreach (array_values($args) as $i => $arg) {
            $form['arg' . ( $i + 1 )] = $arg;
        }

        try {
            $response = ( $this->http ?? new Client() )->post("https://{$this->address}/api/", [
                'form_params' => $form,
                'verify' => false,
                // The call stays on this machine: a redirect would carry the login elsewhere.
                'allow_redirects' => false,
                'http_errors' => false,
                'timeout' => 30,
                'connect_timeout' => 5,
            ]);
        } catch (GuzzleException $e) {
            throw new PanelRefused('unreachable', $e::class);
        }

        $body = (string) $response->getBody();

        if (!$code && $response->getStatusCode() !== 200) {
            $exit = (int) $response->getHeaderLine('Hestia-Exit-Code');

            throw new PanelRefused(self::REASONS[$exit] ?? 'unknown', "{$command} http {$response->getStatusCode()}");
        }

        return $body;
    }
}
