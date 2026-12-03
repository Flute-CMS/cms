<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use Closure;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Throwable;

// APCu is never chosen: cron runs in the CLI, where APCu is off, and would keep a cache of its own.
// A Redis other accounts can reach would hand them the sessions: loopback TCP without a password is never chosen.
final class CacheBackend
{
    private const SOCKETS = [
        '/run/redis/redis-server.sock',
        '/var/run/redis/redis-server.sock',
        '/run/redis/redis.sock',
        '/var/run/redis/redis.sock',
        '/tmp/redis.sock',
    ];

    private const LOOPBACK = '127.0.0.1:6379';

    private const DEFAULTS = [
        'driver' => "\$driver = getenv('CACHE_DRIVER') ?: 'file';",
        'host' => "\$redisHost = getenv('REDIS_HOST') ?: '';",
        'port' => "\$redisPort = getenv('REDIS_PORT') ?: '6379';",
        'namespace' => "'namespace' => getenv('CACHE_NAMESPACE') ?: 'flute',",
    ];

    /** @var Closure(string, string): bool */
    private Closure $answers;

    /** @var Closure(string): bool */
    private Closure $private;

    /** @var Closure(string): bool */
    private Closure $pings;

    /**
     * @param (Closure(string, string): bool)|null $answers address (`host:port` or a socket path), password
     * @param (Closure(string): bool)|null         $private the socket is out of reach of other accounts
     * @param list<string>|null                    $sockets
     * @param (Closure(string): bool)|null         $pings   answers PING, nothing written
     */
    public function __construct(
        ?Closure $answers = null,
        ?Closure $private = null,
        private readonly ?string $file = null,
        private readonly ?array $sockets = null,
        ?Closure $pings = null,
    ) {
        $this->answers = $answers ?? self::roundTrip(...);
        $this->private = $private ?? self::unshared(...);
        $this->pings = $pings ?? self::ping(...);
    }

    public function redis(): ?string
    {
        if (getenv('CACHE_DRIVER') !== false && getenv('CACHE_DRIVER') !== '') {
            return null;
        }

        $named = (string) getenv('REDIS_HOST');
        if ($named !== '') {
            $password = (string) getenv('REDIS_PASSWORD');
            $socket = str_starts_with($named, '/');
            $address = $socket ? $named : $named . ':' . ( getenv('REDIS_PORT') ?: '6379' );
            $closed = $password !== '' || $socket && ( $this->private )($named);

            return $closed && ( $this->answers )($address, $password) ? $address : null;
        }

        foreach ($this->sockets ?? self::SOCKETS as $socket) {
            if (( $this->private )($socket) && ( $this->answers )($socket, '')) {
                return $socket;
            }
        }

        return null;
    }

    public function exposed(): ?string
    {
        if (getenv('REDIS_HOST') !== false) {
            return null;
        }

        foreach ([...( $this->sockets ?? self::SOCKETS ), self::LOOPBACK] as $address) {
            $shared = $address === self::LOOPBACK || @file_exists($address) && !( $this->private )($address);
            if ($shared && ( $this->pings )($address)) {
                return $address;
            }
        }

        return null;
    }

    public function configure(): ?string
    {
        $host = $this->redis();
        $file = $this->file ?? path('config/cache.php');
        $source = @file_get_contents($file);

        if ($host === null || !is_string($source)) {
            return null;
        }

        foreach (self::DEFAULTS as $line) {
            if (substr_count($source, $line) !== 1) {
                logs('installer')->info('config/cache.php was changed by hand; the cache stays as it is.');

                return null;
            }
        }

        $site = 'flute_' . bin2hex(random_bytes(5));
        [$address, $port] = str_starts_with($host, '/') ? [$host, '6379'] : explode(':', $host, 2);
        $source = strtr($source, [
            self::DEFAULTS['driver'] => "\$driver = getenv('CACHE_DRIVER') ?: 'redis';",
            self::DEFAULTS['host'] => '$redisHost = getenv(\'REDIS_HOST\') ?: ' . var_export($address, true) . ';',
            self::DEFAULTS['port'] => '$redisPort = getenv(\'REDIS_PORT\') ?: ' . var_export($port, true) . ';',
            self::DEFAULTS['namespace'] => "'namespace' => getenv('CACHE_NAMESPACE') ?: '{$site}',",
        ]);

        $temp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($temp, $source, LOCK_EX) === false || !@rename($temp, $file)) {
            @unlink($temp);

            return null;
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }

        if ($this->file === null) {
            config()->invalidateCompiledCache();
        }

        return $host;
    }

    private static function unshared(string $socket): bool
    {
        $file = @stat($socket);
        $dir = @stat(dirname($socket));
        if ($file === false || $dir === false) {
            return false;
        }

        $reach = static fn(int $rw, int $x): bool => ( $file['mode'] & $rw ) !== 0 && ( $dir['mode'] & $x ) !== 0;

        // A socket of another tenant's own Redis, or in a folder others write to (they replace it after a
        // restart), is not trusted however tight its mode is.
        return (
            self::trusted($file['uid'])
            && self::trusted($dir['uid'])
            && ( $dir['mode'] & 0o022 ) === 0
            && !$reach(0o006, 0o001)
            && ( !$reach(0o060, 0o010) || self::soleMember($file['gid'], $file['uid']) )
        );
    }

    /** This site's account, or root / a system service account (the Redis server's own). */
    private static function trusted(int $uid): bool
    {
        if (function_exists('posix_geteuid') && $uid === posix_geteuid()) {
            return true;
        }

        $defs = (string) @file_get_contents('/etc/login.defs');

        return $uid < ( preg_match('/^\s*UID_MIN\s+(\d+)/m', $defs, $m) === 1 ? (int) $m[1] : 1000 );
    }

    /**
     * Nobody but this site's user and the socket's owner (the Redis server) is in the group — listed members
     * and accounts whose primary group it is alike; anything unreadable counts as shared.
     * ponytail: primary groups are read from /etc/passwd only; accounts from LDAP/NSS go unseen — name the
     * socket in REDIS_HOST with a password on such hosts.
     */
    private static function soleMember(int $gid, int $ownerUid): bool
    {
        if (
            !function_exists('posix_getgrgid')
            || !function_exists('posix_getpwuid')
            || !function_exists('posix_geteuid')
        ) {
            return false;
        }

        $group = posix_getgrgid($gid);
        $self = posix_getpwuid(posix_geteuid());
        $owner = posix_getpwuid($ownerUid);
        $passwd = @file('/etc/passwd', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($group) || !is_array($self) || !is_array($passwd)) {
            return false;
        }

        $members = $group['members'];
        foreach ($passwd as $line) {
            $fields = explode(':', $line);
            if (count($fields) > 3 && (int) $fields[3] === $gid) {
                $members[] = $fields[0];
            }
        }

        $allowed = [$self['name'], is_array($owner) ? $owner['name'] : $self['name']];

        return array_diff(array_unique($members), $allowed) === [];
    }

    private static function ping(string $address): bool
    {
        try {
            $client = RedisAdapter::createConnection('redis://' . $address, ['timeout' => 1, 'read_timeout' => 1]);

            return (bool) $client->ping();
        } catch (Throwable) {
            return false;
        }
    }

    // A port that accepts a connection proves less than a write and a read back.
    private static function roundTrip(string $address, string $password): bool
    {
        $auth = $password === '' ? '' : ':' . rawurlencode($password) . '@';

        try {
            $client = RedisAdapter::createConnection('redis://' . $auth . $address, [
                'timeout' => 1,
                'read_timeout' => 1,
            ]);
            if ($client instanceof \Predis\ClientInterface) {
                $client->connect();
            }

            $cache = new RedisAdapter($client, 'flute_install_probe');
            $value = bin2hex(random_bytes(8));
            try {
                $cache->save($cache->getItem('probe')->set($value)->expiresAfter(30));

                return ( new RedisAdapter($client, 'flute_install_probe') )->getItem('probe')->get() === $value;
            } finally {
                $cache->deleteItem('probe');
            }
        } catch (Throwable) {
            return false;
        }
    }
}
