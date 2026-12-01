<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Cache;

use Flute\Core\Cache\Adapters\ArrayAdapterCacheDriver;
use Flute\Tests\Support\FluteTestCase;
use Psr\Log\NullLogger;

final class ArrayCacheDriverTest extends FluteTestCase
{
    public function test_array_cache_set_get_delete_and_clear_behaviour(): void
    {
        $cache = $this->cache();

        self::assertSame('fallback', $cache->get('missing', 'fallback'));
        self::assertTrue($cache->set('user.1', ['name' => 'Alice']));
        self::assertTrue($cache->has('user.1'));
        self::assertSame(['name' => 'Alice'], $cache->get('user.1'));

        self::assertTrue($cache->delete('user.1'));
        self::assertFalse($cache->has('user.1'));

        $cache->set('a', 1);
        $cache->set('b', 2);
        self::assertTrue($cache->clear());
        self::assertSame('missing', $cache->get('a', 'missing'));
        self::assertSame('missing', $cache->get('b', 'missing'));
    }

    public function test_a_stored_entity_is_restored_before_the_orm_has_queried_it(): void
    {
        $this->cache();
        $class = \Flute\Core\Database\Entities\FooterSocial::class . "\u{a0}Cycle\u{a0}ORM\u{a0}Proxy";
        $stored = 'O:' . strlen($class) . ':"' . $class . '":1:{s:3:"url";s:4:"/one";}';

        // @mago-expect analysis:mixed-assignment — unserialize returns mixed
        $entity = unserialize($stored);

        self::assertInstanceOf(\Flute\Core\Database\Entities\FooterSocial::class, $entity);
        self::assertInstanceOf(\Cycle\ORM\EntityProxyInterface::class, $entity);
        self::assertSame('/one', $entity->url);
    }

    public function test_callback_is_memoized_and_not_recomputed_until_delete(): void
    {
        $cache = $this->cache();
        $calls = 0;

        $callback = static function () use (&$calls): string {
            $calls++;

            return 'computed-' . $calls;
        };

        self::assertSame('computed-1', $cache->callback('expensive', $callback));
        self::assertSame('computed-1', $cache->callback('expensive', $callback));
        self::assertSame(1, $calls);

        $cache->delete('expensive');

        self::assertSame('computed-2', $cache->callback('expensive', $callback));
        self::assertSame(2, $calls);
    }

    public function test_delete_by_tag_deletes_registered_keys_and_allows_reregistering_same_key(): void
    {
        $cache = $this->cache();

        $cache->set('builder.page.1', 'first');
        $cache->tagKey('builder-pages', 'builder.page.1');
        $cache->deleteByTag('builder-pages');

        self::assertSame('missing', $cache->get('builder.page.1', 'missing'));

        $cache->set('builder.page.1', 'second');
        $cache->tagKey('builder-pages', 'builder.page.1');
        $cache->deleteByTag('builder-pages');

        self::assertSame('missing', $cache->get('builder.page.1', 'missing'));
    }

    public function test_clear_resets_tag_memory_so_keys_can_be_registered_again(): void
    {
        $cache = $this->cache();

        $cache->set('settings', 'before');
        $cache->tagKey('config', 'settings');
        $cache->clear();

        $cache->set('settings', 'after');
        $cache->tagKey('config', 'settings');
        $cache->deleteByTag('config');

        self::assertSame('missing', $cache->get('settings', 'missing'));
    }

    private function cache(): ArrayAdapterCacheDriver
    {
        return new ArrayAdapterCacheDriver([], new NullLogger());
    }
}
