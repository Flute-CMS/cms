<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Core\Modules\Installer\Services\CacheBackend;
use Flute\Tests\Support\FluteTestCase;

final class CacheBackendTest extends FluteTestCase
{
    private const ENVIRONMENT = ['CACHE_DRIVER', 'REDIS_HOST', 'REDIS_PORT', 'REDIS_PASSWORD'];

    private string $file;

    /** @var array<string, string|false> */
    private array $environment = [];

    public static function setUpBeforeClass(): void
    {
        require_once BASE_PATH . 'tests/Support/logs_stub.php';
        require_once BASE_PATH . 'app/Helpers/Utils.php';
    }

    protected function setUp(): void
    {
        parent::setUp();

        // A runner with a Redis of its own names it there, and the environment wins over what is found.
        foreach (self::ENVIRONMENT as $key) {
            $this->environment[$key] = getenv($key);
            putenv($key);
        }

        $this->file = sys_get_temp_dir() . '/flute-cache-' . bin2hex(random_bytes(4)) . '.php';
        copy(BASE_PATH . 'config/cache.php', $this->file);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);

        foreach ($this->environment as $key => $value) {
            putenv($value === false ? $key : "{$key}={$value}");
        }

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        // The file prefers the environment, and the runner gives every worker its own namespace there.
        $own = getenv('CACHE_NAMESPACE');
        putenv('CACHE_NAMESPACE');

        try {
            return (array) include $this->file;
        } finally {
            if ($own !== false) {
                putenv('CACHE_NAMESPACE=' . $own);
            }
        }
    }

    private static function yes(): \Closure
    {
        return static fn(): bool => true;
    }

    public function test_a_socket_only_the_site_reaches_becomes_the_default_driver(): void
    {
        $socket = '/run/redis/redis-server.sock';
        $backend = new CacheBackend(
            static fn(string $address, string $password): bool => $address === $socket && $password === '',
            static fn(string $path): bool => $path === $socket,
            $this->file,
        );

        self::assertSame($socket, $backend->configure());

        $config = $this->load();
        self::assertSame('redis', $config['driver']);
        self::assertSame('redis://' . $socket, $config['client']);
        self::assertMatchesRegularExpression('/^flute_[0-9a-f]{10}$/', $config['namespace']);
    }

    public function test_a_socket_other_accounts_reach_is_not_chosen_but_is_named(): void
    {
        $written = [];
        $backend = new CacheBackend(
            static function (string $address) use (&$written): bool {
                $written[] = $address;

                return true;
            },
            static fn(): bool => false,
            $this->file,
            [$this->file],
            self::yes(),
        );

        self::assertNull($backend->configure());
        self::assertSame('file', $this->load()['driver']);
        self::assertSame($this->file, $backend->exposed());
        self::assertSame([], $written);
    }

    public function test_socket_permissions_decide_who_reaches_it(): void
    {
        $dir = sys_get_temp_dir() . '/flute-redis-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $socket = $dir . '/redis.sock';
        touch($socket);
        chmod($socket, 0o666);

        try {
            chmod($dir, 0o755);
            self::assertNull(( new CacheBackend(self::yes(), null, $this->file, [$socket]) )->redis());

            chmod($dir, 0o700);
            self::assertSame($socket, ( new CacheBackend(self::yes(), null, $this->file, [$socket]) )->redis());

            chmod($dir, 0o730);
            self::assertNull(
                ( new CacheBackend(self::yes(), null, $this->file, [$socket]) )->redis(),
                'a folder others write to lets them put their own socket in its place',
            );
            chmod($dir, 0o700);

            $group = posix_getgrgid((int) filegroup($socket));
            if (
                is_array($group)
                && array_diff($group['members'], [posix_getpwuid(posix_geteuid())['name'] ?? '']) !== []
            ) {
                chmod($socket, 0o660);
                chmod($dir, 0o750);
                self::assertNull(
                    ( new CacheBackend(self::yes(), null, $this->file, [$socket]) )->redis(),
                    'owning the socket does not make a group others share private',
                );
            }
        } finally {
            chmod($dir, 0o755);
            @unlink($socket);
            @rmdir($dir);
        }
    }

    public function test_loopback_without_a_password_is_never_chosen_but_is_named(): void
    {
        $asked = [];
        $backend = new CacheBackend(
            static function (string $address) use (&$asked): bool {
                $asked[] = $address;

                return $address === '127.0.0.1:6379';
            },
            static fn(): bool => false,
            $this->file,
            [],
            static fn(string $address): bool => $address === '127.0.0.1:6379',
        );

        self::assertNull($backend->configure());
        self::assertSame('127.0.0.1:6379', $backend->exposed());
        self::assertNotContains('127.0.0.1:6379', $asked);
    }

    public function test_a_redis_that_does_not_answer_is_not_chosen(): void
    {
        $nowhere = sys_get_temp_dir() . '/flute-no-redis-' . bin2hex(random_bytes(4)) . '.sock';
        touch($nowhere);

        try {
            self::assertNull(( new CacheBackend(null, self::yes(), $this->file, [$nowhere]) )->configure());
            self::assertSame('file', $this->load()['driver']);
        } finally {
            @unlink($nowhere);
        }
    }

    public function test_a_hand_edited_config_is_not_rewritten(): void
    {
        file_put_contents($this->file, "<?php\n\nreturn ['driver' => 'memcached'];\n");

        self::assertNull(( new CacheBackend(self::yes(), self::yes(), $this->file) )->configure());
        self::assertSame(['driver' => 'memcached'], $this->load());
    }

    public function test_an_environment_that_names_a_driver_decides(): void
    {
        putenv('CACHE_DRIVER=file');

        try {
            self::assertNull(( new CacheBackend(self::yes(), self::yes(), $this->file) )->redis());
        } finally {
            putenv('CACHE_DRIVER');
        }
    }

    public function test_a_named_redis_needs_a_password_and_is_the_only_one_asked(): void
    {
        putenv('REDIS_HOST=10.0.0.5');
        putenv('REDIS_PORT=6380');
        $asked = [];
        $backend = new CacheBackend(
            static function (string $address, string $password) use (&$asked): bool {
                $asked[] = [$address, $password];

                return true;
            },
            self::yes(),
            $this->file,
        );

        try {
            self::assertNull($backend->redis());

            putenv('REDIS_PASSWORD=secret');
            self::assertSame('10.0.0.5:6380', $backend->configure());
        } finally {
            putenv('REDIS_HOST');
            putenv('REDIS_PORT');
            putenv('REDIS_PASSWORD');
        }

        self::assertSame([['10.0.0.5:6380', 'secret']], $asked);
        self::assertSame('redis://10.0.0.5:6380', $this->load()['client']);
    }
}
