<?php

declare(strict_types = 1);

namespace Flute\Core\Storage\Backup;

use Cycle\Database\Config\DriverConfig;
use Cycle\Database\Config\MySQL\SocketConnectionConfig as MySqlSocket;
use Cycle\Database\Config\MySQL\TcpConnectionConfig as MySqlTcp;
use Cycle\Database\Config\PDOConnectionConfig;
use Cycle\Database\Config\Postgres\TcpConnectionConfig as PostgresTcp;
use PDO;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * No shell (argv array), so creds cannot be shell-injected; the password goes via the environment, off the process list.
 */
final class DatabaseDumper
{
    /**
     * @param DriverConfig<PDOConnectionConfig>|null $driver the site's connection; null reads `config/database.php`
     */
    public function __construct(
        private ?DriverConfig $driver = null,
        private ?ExecutableFinder $finder = null,
    ) {
    }

    /**
     * @throws RuntimeException with the dump tool's own error when the dump cannot be made
     */
    public function dumpTo(string $target): void
    {
        $driver = $this->driver ?? $this->siteDriver();

        // Hosts that disable proc_open still allow PDO: a slower dump in PHP beats no backup.
        if (!function_exists('proc_open')) {
            ( new PdoDumper($this->pdo()) )->dumpConsistent($target);

            return;
        }

        [$candidates, $args, $env] = $this->command($driver);

        $binary = null;
        foreach ($candidates as $candidate) {
            $binary = ( $this->finder ?? new ExecutableFinder() )->find($candidate);
            if ($binary !== null) {
                break;
            }
        }

        if ($binary === null) {
            throw new RuntimeException('None of ' . implode(', ', $candidates) . ' is installed on the server.');
        }

        $out = fopen($target, 'wb');
        if ($out === false) {
            throw new RuntimeException('Cannot write the dump to ' . $target . '.');
        }

        $errors = '';
        $written = true;
        $process = new Process([$binary, ...$args], null, $env, null, null);
        // The dump streams into $target; Process would otherwise keep a second full copy in its own buffer.
        $process->disableOutput();

        try {
            $process->run(static function (string $type, string $chunk) use ($out, &$errors, &$written): void {
                if ($type === Process::OUT) {
                    $written = $written && fwrite($out, $chunk) === strlen($chunk);
                } elseif (strlen($errors) < 4096) {
                    $errors .= $chunk;
                }
            });
        } finally {
            $written = fclose($out) && $written;
        }

        if (!$written) {
            @unlink($target);

            throw new RuntimeException('Cannot write the dump to ' . $target . '.');
        }

        if (!$process->isSuccessful() || (int) filesize($target) === 0) {
            @unlink($target);
            $reason = trim($errors) !== '' ? trim($errors) : 'exit code ' . (string) $process->getExitCode();

            throw new RuntimeException(basename($binary) . ' failed: ' . $reason);
        }
    }

    /** A connection of its own: a dump's snapshot must not share the site's transaction state. */
    public function pdo(): PDO
    {
        $connection = ( $this->driver ?? $this->siteDriver() )->connection;

        return new PDO($connection->getDsn(), $connection->getUsername(), $connection->getPassword());
    }

    /**
     * @return array{list<string>, list<string>, array<string, string>}
     */
    private function command(DriverConfig $driver): array
    {
        $connection = $driver->connection;
        $user = (string) $connection->getUsername();
        $password = (string) $connection->getPassword();

        if ($connection instanceof PostgresTcp) {
            return [
                ['pg_dump'],
                [
                    '--no-owner',
                    '-h',
                    $connection->host,
                    '-p',
                    (string) $connection->port,
                    '-U',
                    $user,
                    $connection->database,
                ],
                ['PGPASSWORD' => $password],
            ];
        }

        $target = match (true) {
            $connection instanceof MySqlTcp => ['-h' . $connection->host, '-P' . (string) $connection->port],
            $connection instanceof MySqlSocket => ['--socket=' . $connection->socket],
            default => throw new RuntimeException('Database dumps support MySQL, MariaDB and PostgreSQL only.'),
        };

        return [
            ['mariadb-dump', 'mysqldump'],
            [
                '--single-transaction',
                '--no-tablespaces',
                '--skip-comments',
                ...$target,
                '-u' . $user,
                $connection->database,
            ],
            ['MYSQL_PWD' => $password],
        ];
    }

    /**
     * @return DriverConfig<PDOConnectionConfig>
     */
    private function siteDriver(): DriverConfig
    {
        $database = (string) config('database.default', 'default');
        $name = (string) config('database.databases.' . $database . '.connection', $database);
        $driver = config('database.connections.' . $name);

        if (!$driver instanceof DriverConfig) {
            throw new RuntimeException('Database connection "' . $name . '" is not configured.');
        }

        return $driver;
    }
}
