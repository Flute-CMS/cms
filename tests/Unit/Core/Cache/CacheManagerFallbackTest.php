<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Cache;

use Flute\Core\Cache\Adapters\FileSystemAdapterCacheDriver;
use Flute\Core\Cache\CacheManager;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;

final class CacheManagerFallbackTest extends FluteTestCase
{
    public function test_unreachable_redis_falls_back_to_file_driver(): void
    {
        $directory = sys_get_temp_dir() . '/flute-cache-fallback-' . uniqid();

        $manager = new CacheManager(new NullLogger());
        // Port 1 is never Redis: the manager must fall back to files, not 500 the site.
        $adapter = $manager->create([
            'driver' => 'redis',
            'client' => 'redis://127.0.0.1:1?timeout=1',
            'namespace' => 'test',
            'directory' => $directory,
        ]);

        self::assertInstanceOf(FileSystemAdapterCacheDriver::class, $adapter);
        self::assertTrue($adapter->set('key', 'value'));
        self::assertSame('value', $adapter->get('key'));

        $adapter->clear();
    }

    public function test_a_server_that_did_not_answer_is_not_asked_again_at_once(): void
    {
        $directory = sys_get_temp_dir() . '/flute-cache-down-' . uniqid();
        mkdir($directory);
        $errors = 0;
        $logger = new class($errors) extends \Psr\Log\AbstractLogger {
            public function __construct(
                private int &$errors,
            ) {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->errors += $level === 'error' ? 1 : 0;
            }
        };
        $config = ['driver' => 'redis', 'client' => 'redis://127.0.0.1:1?timeout=1', 'directory' => $directory];

        try {
            self::assertInstanceOf(FileSystemAdapterCacheDriver::class, ( new CacheManager($logger) )->create($config));
            self::assertInstanceOf(FileSystemAdapterCacheDriver::class, ( new CacheManager($logger) )->create($config));
            self::assertSame(1, $errors, 'the second request goes to files without trying the server');

            touch($directory . '/.down-redis', time() - 60);
            clearstatcache();
            ( new CacheManager($logger) )->create($config);
            self::assertSame(2, $errors, 'after the pause the server is tried again');
        } finally {
            exec('rm -rf ' . escapeshellarg($directory));
        }
    }
}
