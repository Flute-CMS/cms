<?php

declare(strict_types = 1);

namespace Flute\Core\Kernel {
    function is_performance(): bool
    {
        return defined('FLUTE_PAGE_CACHE_QUEUE_TEST') ? config('app.is_performance') === true : \is_performance();
    }
}

namespace Flute\Tests\Integration\Core {
    use Flute\Core\Cache\AbstractCacheDriver;
    use Flute\Core\Cache\CacheKeys;
    use Flute\Core\Cache\SWRQueue;
    use Flute\Core\Database\DatabaseConnection;
    use Flute\Core\Kernel\PageCacheStore;
    use Flute\Core\Queue\Jobs\RefreshPageCache;
    use Flute\Core\Queue\QueueService;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\IntegrationTestCase;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use Symfony\Component\HttpFoundation\Response;

    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    final class PageCacheQueueTest extends IntegrationTestCase
    {
        protected static function ownedTables(): array
        {
            return ['queue_jobs'];
        }

        public function test_stale_page_is_served_while_only_one_job_renders_it(): void
        {
            [$store, $request, $key, $body, $expires, $queue] = $this->page();
            self::assertSame(0, $queue->drainBatch());

            self::assertNull($store->tryServeFront($request));
            $stale = $store->tryServe($request);
            self::assertNotNull($stale);
            self::assertSame('HIT', $stale->headers->get('X-Page-Cache'));
            self::assertSame($body, $stale->getContent());
            $repeat = ( new PageCacheStore() )->tryServe(clone $request);
            self::assertSame($body, $repeat?->getContent());
            self::assertSame($expires, PageCacheStore::frontExpires($key));
            self::assertFalse(SWRQueue::hasTasks());
            self::assertCount(
                1,
                db()
                    ->select()
                    ->from('queue_jobs')
                    ->where('type', RefreshPageCache::class)
                    ->where('id', '>', $this->rowMark('queue_jobs'))
                    ->fetchAll(),
            );

            self::assertTrue($queue->workOnce());
            self::assertGreaterThan(time(), PageCacheStore::frontExpires($key));
            $fresh = ( new PageCacheStore() )->tryServeFront(clone $request);
            self::assertNotNull($fresh);
            self::assertNotSame($body, $fresh->getContent());
        }

        public function test_stale_page_falls_through_to_normal_render_without_a_consumer(): void
        {
            [$store, $request, , , , $queue] = $this->page(warmed: true);
            self::assertFalse($queue->hasBackgroundConsumer());
            self::assertNull($store->tryServe($request));
            self::assertCount(
                0,
                db()
                    ->select()
                    ->from('queue_jobs')
                    ->where('type', RefreshPageCache::class)
                    ->where('id', '>', $this->rowMark('queue_jobs'))
                    ->fetchAll(),
            );

            $body = str_repeat('<p>Inline page</p>', 20);
            $store->store($request, new Response($body));
            SWRQueue::run();
            self::assertSame($body, $store->tryServeFront($request)?->getContent());
        }

        public function test_demand_renews_warmed_page_while_it_is_still_fresh(): void
        {
            [$store, $request, $key, $body, $expires, $queue] = $this->page(warmed: true, offset: 4);
            self::assertSame(0, $queue->drainBatch());

            $private = clone $request;
            $private->cookies->set('other', 'value');
            self::assertNull($store->tryServe($private));
            self::assertFalse($queue->workOnce());

            self::assertGreaterThan(time(), $expires);
            self::assertSame($body, $store->tryServe($request)?->getContent());
            self::assertSame($expires, PageCacheStore::frontExpires($key));
            self::assertTrue($queue->workOnce());
            self::assertGreaterThan($expires, PageCacheStore::frontExpires($key));
            self::assertNull($store->tryServeFront($request));
            self::assertNull($store->tryServe($private));
            $cache = cache();
            self::assertInstanceOf(AbstractCacheDriver::class, $cache);
            $cache->flushMemory();
            $fresh = $store->tryServe($request);
            self::assertNotNull($fresh);
            self::assertNotSame($body, $fresh->getContent());
            self::assertFalse($queue->workOnce());
        }

        public function test_expired_warmed_page_uses_queue_but_invalidation_drops_its_job(): void
        {
            [$store, $request, $key, $body, , $queue] = $this->page(warmed: true);
            self::assertSame(0, $queue->drainBatch());
            self::assertSame($body, $store->tryServe($request)?->getContent());
            self::assertSame($body, $store->tryServe($request)?->getContent());

            PageCacheStore::flush();
            self::assertNull($store->tryServe($request));
            self::assertTrue($queue->workOnce());
            self::assertNull(PageCacheStore::frontExpires($key));
            self::assertNull($store->tryServe($request));
            self::assertFalse($queue->workOnce());
        }

        /** @return array{PageCacheStore, FluteRequest, string, string, int, QueueService} */
        private function page(bool $warmed = false, int $offset = -1): array
        {
            define('FLUTE_PAGE_CACHE_QUEUE_TEST', true);
            $app = $this->bootApp('/');
            $app->get(DatabaseConnection::class)->getOrm();
            $this->setAside('queue_jobs', [], 'available_at', '2099-01-01 00:00:00');
            config()->set('app.is_performance', true);
            config()->set('app.debug', false);
            config()->set('app.debug_ips', []);
            config()->set('app.development_mode', false);
            config()->saveOne('app');
            config()->set('queue.default', 'sync');
            cache()->delete('queue.worker.heartbeat');
            SWRQueue::flush();

            $store = new PageCacheStore();
            $request = FluteRequest::create('http://localhost/?page_cache_test=' . bin2hex(random_bytes(8)));
            $key = $store->frontKey($request);
            self::assertNotNull($key);
            $body = str_repeat('<p>Expired page</p>', 20);
            $expires = time() + $offset;
            $entry = ['body' => $body, 'expires' => $expires, 'warmed' => $warmed];
            PageCacheStore::writeFront($key, $entry);
            if ($offset > 0) {
                $cacheKey = $store->getKey($request);
                self::assertNotNull($cacheKey);
                cache()->set($cacheKey, $entry, $offset, [CacheKeys::PAGE_CACHE_TAG]);
            }

            return [$store, $request, $key, $body, $expires, $app->get(QueueService::class)];
        }
    }
}
