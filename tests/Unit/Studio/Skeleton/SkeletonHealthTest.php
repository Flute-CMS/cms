<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Skeleton;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Cache\Contracts\CacheInterface;
use Flute\Core\Modules\Studio\Revisions\VersionStore;
use Flute\Core\Modules\Studio\Site\DraftSite;
use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Site\SiteSnapshot;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Modules\Studio\Skeleton\SkeletonHealth;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;

final class SkeletonHealthTest extends FluteTestCase
{
    private const GOOD = ['standard' => ['template' => '<div>{{&main}}</div>', 'css' => '', 'label' => 'good']];

    private const BAD = ['standard' => ['template' => '<div>{{&header}}</div>', 'css' => '', 'label' => 'bad']];

    private DatabaseInterface $db;
    private SiteLayers $layers;
    private SiteView $view;
    private CacheInterface $cache;
    private SkeletonHealth $health;
    private SitePublisher $publisher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = SiteDatabase::make();
        $this->layers = new SiteLayers($this->db, new LayerJournal(false));
        $this->view = new SiteView($this->layers);
        $this->cache = self::cache();
        $this->health = new SkeletonHealth($this->layers, $this->view, $this->db, $this->cache);
        $this->publisher = new SitePublisher($this->db, $this->layers, null, null, health: $this->health);
        $this->renders(new PublishedSite($this->layers, cache: false));

        $this->layers->write('skeleton', self::GOOD, 0);
        $this->publisher->publish(['skeleton'], []);
        $this->layers->write('skeleton', self::BAD, 1);
        $this->publisher->publish(['skeleton'], []);
    }

    public function test_three_fallbacks_revert_published_and_keep_draft(): void
    {
        $this->cache->set(CacheKeys::STUDIO_SITE_PUBLISHED, 'stale');

        $this->health->fallback('contract');
        $this->health->fallback('contract');
        self::assertSame(self::BAD, $this->layers->get('skeleton')['published'], 'two fallbacks are not enough');

        $this->health->fallback('contract');

        $row = $this->layers->get('skeleton');
        self::assertSame(self::GOOD, $row['published']);
        self::assertSame(self::BAD, $row['draft']);
        self::assertSame(['skeleton'], $this->layers->dirty());
        self::assertFalse(
            $this->cache->has(CacheKeys::STUDIO_SITE_PUBLISHED),
            'visitors must not keep the cached entry',
        );
        self::assertFalse($this->cache->has(CacheKeys::STUDIO_SKELETON_HEALTH));

        $latest = $this->publisher->history()[0];
        self::assertSame(['rollback', SkeletonHealth::NOTE, ['skeleton']], [
            $latest['kind'],
            $latest['note'],
            $latest['layers'],
        ]);

        self::assertSame(
            self::GOOD,
            ( new VersionStore($this->db) )->state($latest['id'])['layers']['skeleton'] ?? null,
            'restoring this version must not bring the broken template back',
        );

        $this->health->fallback('contract');
        self::assertCount(3, $this->publisher->history(), 'disarmed: nothing more is recorded');
    }

    public function test_first_publish_reverts_to_nothing(): void
    {
        $db = SiteDatabase::make();
        $layers = new SiteLayers($db, new LayerJournal(false));
        $view = new SiteView($layers);
        ( new \ReflectionProperty(SiteView::class, 'current') )->setValue(
            $view,
            new PublishedSite($layers, cache: false),
        );
        $health = new SkeletonHealth($layers, $view, $db, self::cache());
        $layers->write('skeleton', self::BAD, 0);
        ( new SitePublisher($db, $layers, null, null, health: $health) )->publish(['skeleton'], []);

        foreach ([1, 2, 3] as $_) {
            $health->fallback('throw');
        }

        self::assertNull($layers->get('skeleton')['published']);
        self::assertSame(self::BAD, $layers->get('skeleton')['draft']);
    }

    public function test_draft_renders_do_not_count(): void
    {
        $this->renders(new DraftSite($this->layers));

        foreach ([1, 2, 3, 4] as $_) {
            $this->health->fallback('contract');
        }

        self::assertSame(self::BAD, $this->layers->get('skeleton')['published']);
        self::assertSame(0, $this->cache->get(CacheKeys::STUDIO_SKELETON_HEALTH)['count']);
    }

    public function test_window_expired_disarms(): void
    {
        $armed = $this->cache->get(CacheKeys::STUDIO_SKELETON_HEALTH);
        self::assertIsArray($armed);
        self::assertGreaterThan(time() + SkeletonHealth::WINDOW - 5, $armed['until']);
        $this->cache->set(CacheKeys::STUDIO_SKELETON_HEALTH, ['until' => time() - 1] + $armed);

        foreach ([1, 2, 3] as $_) {
            $this->health->fallback('contract');
        }

        self::assertSame(self::BAD, $this->layers->get('skeleton')['published']);
        self::assertFalse($this->cache->has(CacheKeys::STUDIO_SKELETON_HEALTH));
    }

    public function test_a_later_change_of_the_published_value_disarms(): void
    {
        $row = $this->layers->get('skeleton');
        $this->layers->publish(
            'skeleton',
            ['standard' => ['template' => '{{&main}}', 'css' => '', 'label' => '']],
            $row['revision'],
            false,
        );

        foreach ([1, 2, 3] as $_) {
            $this->health->fallback('contract');
        }

        self::assertSame('{{&main}}', $this->layers->get('skeleton')['published']['standard']['template']);
    }

    public function test_publish_without_the_skeleton_layer_does_not_arm(): void
    {
        $this->cache->delete(CacheKeys::STUDIO_SKELETON_HEALTH);
        $this->layers->write('css', 'body{color:red}', 0);
        $this->publisher->publish(['css'], []);

        self::assertFalse($this->cache->has(CacheKeys::STUDIO_SKELETON_HEALTH));
    }

    private function renders(SiteSnapshot $site): void
    {
        ( new \ReflectionProperty(SiteView::class, 'current') )->setValue($this->view, $site);
    }

    private static function cache(): CacheInterface
    {
        return new class implements CacheInterface {
            /** @var array<string, mixed> */
            private array $store = [];

            public function get(string $key, $default = null)
            {
                return $this->store[$key] ?? $default;
            }

            public function set(string $key, $value, int $ttl = 0, array $tags = []): bool
            {
                $this->store[$key] = $value;

                return true;
            }

            public function has(string $key): bool
            {
                return array_key_exists($key, $this->store);
            }

            public function callback(string $key, callable $callback, int $ttl = 0, array $tags = [])
            {
                return $this->store[$key] ??= $callback();
            }

            public function delete(string $key): bool
            {
                unset($this->store[$key]);

                return true;
            }

            public function clear(): bool
            {
                $this->store = [];

                return true;
            }

            public function tagKey(string $tag, string $key): void
            {
            }

            public function deleteByTag(string $tag): void
            {
            }

            public function deleteImmediately(string $key): bool
            {
                return $this->delete($key);
            }
        };
    }
}
