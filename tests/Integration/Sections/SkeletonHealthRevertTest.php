<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Auth\Providers\AuthServiceProvider;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Skeleton\SkeletonHealth;
use Flute\Core\Modules\Studio\Skeleton\SkeletonRenderer;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A published site template that keeps falling back is put back, on the real schema and the real cache. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SkeletonHealthRevertTest extends IntegrationTestCase
{
    private const GOOD = ['standard' => ['template' => '<div>{{&main}}</div>', 'css' => '', 'label' => 'good']];

    private const BAD = ['standard' => ['template' => '<div>{{&header}}</div>', 'css' => '', 'label' => 'bad']];

    public function test_three_fallbacks_put_the_previous_published_template_back(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $layers = $app->get(SiteLayers::class);
        $publisher = $app->get(SitePublisher::class);
        $health = $app->get(SkeletonHealth::class);

        $told = static fn(): int => db()->select()->from('notifications')->where('url', 'like', '%?studio=1')->count();
        $before = $told();

        try {
            $this->wipe();

            $layers->write('skeleton', self::GOOD, 0);
            $publisher->publish(['skeleton'], []);
            $layers->write('skeleton', self::BAD, 1);
            $publisher->publish(['skeleton'], []);
            self::assertSame(
                self::BAD,
                ( new PublishedSite($layers, cache: true) )->layer('skeleton'),
                'cached as visitors get it',
            );

            $health->fallback('contract');
            $health->fallback('contract');
            self::assertSame(self::BAD, $layers->get('skeleton')['published']);
            $health->fallback('contract');

            self::assertSame(self::GOOD, $layers->get('skeleton')['published']);
            self::assertSame(self::GOOD, ( new PublishedSite($layers, cache: true) )->layer('skeleton'));
            self::assertSame(self::BAD, $layers->get('skeleton')['draft']);

            $latest = $publisher->history()[0];
            self::assertSame(['rollback', SkeletonHealth::NOTE], [$latest['kind'], $latest['note']]);
            self::assertCount(3, $publisher->history());
            self::assertGreaterThan($before, $told(), 'people who can publish are told');
        } finally {
            $this->wipe();
            db()->delete('notifications')->where('url', 'like', '%?studio=1')->run();
            cache()->deleteImmediately(\Flute\Core\Cache\CacheKeys::STUDIO_SITE_PUBLISHED);
            cache()->delete(\Flute\Core\Cache\CacheKeys::STUDIO_SKELETON_HEALTH);
        }
    }

    public function test_the_container_gives_the_renderer_and_the_publisher_the_same_guard(): void
    {
        $app = $this->bootApp('/');
        $health = $app->get(SkeletonHealth::class);

        foreach ([
            [SkeletonRenderer::class, 'health'],
            [SitePublisher::class,    'health'],
        ] as [$class, $property]) {
            self::assertSame(
                $health,
                ( new \ReflectionProperty($class, $property) )->getValue($app->get($class)),
                $class,
            );
        }
    }

    public function test_every_auth_page_route_is_an_auth_page(): void
    {
        $this->bootApp('/');
        $pages = [];

        foreach (router()->getRoutes() as $route) {
            $action = $route->getDefault('_controller');
            $class = is_array($action) ? (string) ( $action[0] ?? '' ) : (string) ( is_string($action) ? $action : '' );
            $path = $route->getPath();

            // Not pages: the provider redirect and the JSON endpoint.
            if (
                !str_starts_with(ltrim($class, '\\'), 'Flute\\Core\\Modules\\Auth\\Controllers\\')
                || !in_array('GET', $route->getMethods(), true)
                || $path === '/social/{provider}'
                || str_starts_with($path, '/api/')
            ) {
                continue;
            }

            $pages[] = (string) preg_replace('/\{[^}]+\}/', 'x', $path);
        }

        self::assertContains('/login', $pages, 'the router listed the auth routes');
        self::assertContains('/confirm/x', $pages);

        foreach ($pages as $path) {
            self::assertTrue(AuthServiceProvider::isPage($path), $path);
        }

        self::assertTrue(AuthServiceProvider::isPage('/forgot-password'));
        self::assertTrue(AuthServiceProvider::isPage('/reset/x'));
    }

    private function wipe(): void
    {
        db()->delete(SiteLayers::TABLE)->run();
        db()->delete(SitePublisher::VERSIONS)->run();
    }
}
