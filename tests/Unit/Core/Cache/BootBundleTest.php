<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Cache;

use Flute\Core\Cache\Adapters\FileSystemAdapterCacheDriver;
use Flute\Core\Cache\SWRQueue;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;

/** Each driver built here stands for one request: they share nothing but the store on disk. */
final class BootBundleTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/flute_boot_bundle_' . bin2hex(random_bytes(4));
        SWRQueue::flush();
    }

    protected function tearDown(): void
    {
        SWRQueue::flush();
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function test_what_one_boot_read_the_next_request_gets_without_asking_the_store(): void
    {
        $this->request(false)->set('modules', ['a', 'b']);
        $this->boot(['modules']);

        // The store changes behind the driver's back: only a copy can still answer with the old value.
        $this->store()->set('modules', ['changed']);

        $next = $this->request();
        self::assertSame(['a', 'b'], $next->get('modules'));
        self::assertSame(['changed'], $this->request(false)->get('modules'), 'the console never reads the bundle');
    }

    public function test_writing_or_deleting_a_bundled_key_drops_the_copy(): void
    {
        $this->request(false)->set('modules', 'old');
        $this->request(false)->set('themes', 'old');
        $this->boot(['modules', 'themes']);

        $this->request(false)->set('modules', 'new');
        self::assertSame('new', $this->request()->get('modules'));

        $this->boot(['modules', 'themes']);
        $this->request(false)->delete('themes');
        self::assertSame('gone', $this->request()->get('themes', 'gone'));
    }

    public function test_a_tag_invalidation_drops_the_copy(): void
    {
        $this->request(false)->set('modules', 'old', 0, ['mods']);
        $this->boot(['modules']);

        $this->request(false)->deleteByTag('mods');

        self::assertSame('gone', $this->request()->get('modules', 'gone'));
    }

    public function test_a_key_the_request_wrote_itself_is_not_bundled(): void
    {
        $this->request(false)->set('modules', 'kept');
        $this->request(false)->set('counter', 1);

        $request = $this->request();
        $request->get('modules');
        $request->get('counter');
        $request->set('counter', 2);
        $request->endBoot();
        self::afterResponse();

        $this->store()->set('modules', 'changed');
        $this->store()->set('counter', 3);

        $next = $this->request();
        self::assertSame('kept', $next->get('modules'));
        self::assertSame(3, $next->get('counter'));
    }

    private function boot(array $keys): void
    {
        $request = $this->request();

        foreach ($keys as $key) {
            $request->get($key);
        }

        $request->endBoot();
        self::afterResponse();
    }

    /**
     * Not the queue's own runner: it takes a machine-wide lock, so a running dev server could decide these tests.
     */
    private static function afterResponse(): void
    {
        $tasks = new \ReflectionProperty(SWRQueue::class, 'tasks');

        foreach ($tasks->getValue() as $task) {
            $task();
        }

        SWRQueue::flush();
    }

    /** Writes that no driver hears about. */
    private function store(): FileSystemAdapterCacheDriver
    {
        return new class(['directory' => $this->dir], new NullLogger()) extends FileSystemAdapterCacheDriver {
            protected function bundlesBoot(): bool
            {
                return false;
            }

            public function set(string $key, $value, int $ttl = 0, array $tags = []): bool
            {
                $item = $this->cache->getItem($key);
                $item->set($value);

                return $this->cache->save($item);
            }
        };
    }

    private function request(bool $web = true): FileSystemAdapterCacheDriver
    {
        return new class(['directory' => $this->dir], new NullLogger(), $web) extends FileSystemAdapterCacheDriver {
            public function __construct(
                array $config,
                \Psr\Log\LoggerInterface $logger,
                private readonly bool $web,
            ) {
                parent::__construct($config, $logger);
            }

            protected function bundlesBoot(): bool
            {
                return $this->web;
            }
        };
    }
}
