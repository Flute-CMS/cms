<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Home\Controllers\HomeController;
use Flute\Core\Modules\Page\Services\PageManager;
use Flute\Core\Modules\Page\Services\WidgetManager;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\UserService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET / serves the section home whenever a page with slug 'home' is published; without one, the classic theme.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HomeCutoverTest extends IntegrationTestCase
{
    private const HERO_MARKER = 'fs-hero__title';

    public function test_published_home_takes_over_without_any_flag(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $home = $app->get(HomeController::class);
        $page = null;
        $parked = $this->parkExistingHome();

        try {
            self::assertStringNotContainsString(self::HERO_MARKER, $this->body($home->index()));

            $service = $app->get(SectionPageService::class);
            $page = $service->create('Home');
            $rev = $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'Главная', 'slug' => 'home', 'seo' => ['description' => '']],
                    'sections' => [
                        [
                            'id' => 'home_hero',
                            'type' => 'hero',
                            'settings' => [
                                'title' => 'Добро пожаловать',
                                'subtitle' => 'Собери главную из готовых секций в Studio',
                                'cta_label' => 'Discord',
                                'cta_url' => '/',
                            ],
                        ],
                    ],
                ],
                0,
            );

            self::assertStringNotContainsString(self::HERO_MARKER, $this->body($home->index()));

            $service->publish($page->id, $rev);

            $body = $this->body($home->index());
            self::assertStringContainsString(self::HERO_MARKER, $body);
            self::assertStringContainsString('Добро пожаловать', $body);
        } finally {
            if ($page !== null && isset($page->id)) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            $this->restoreHome($parked);
            $app->get(SlugMap::class)->invalidate();
        }
    }

    public function test_studio_opens_a_home_that_was_never_published(): void
    {
        $app = $this->bootApp('/');
        request()->query->set('studio', 'canvas');
        $app->get(DatabaseConnection::class)->getOrm();
        $home = $app->get(HomeController::class);
        $parked = $this->parkExistingHome();
        $page = null;
        [$editor, $role] = $this->editor();

        try {
            $service = $app->get(SectionPageService::class);
            $page = $service->create('Home');
            $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'Home', 'slug' => 'home', 'seo' => ['description' => '']],
                    'sections' => [['id' => 'home_hero', 'type' => 'hero', 'settings' => ['title' => 'Draft hero']]],
                ],
                0,
            );

            self::assertStringContainsString('Draft hero', $this->body($home->index()));

            user()->clearCurrentUser();
            self::assertStringNotContainsString(
                'Draft hero',
                $this->body($home->index()),
                'visitors never see a draft',
            );
        } finally {
            if ($page !== null) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            $editor->delete();
            $role->delete();
            $this->restoreHome($parked);
            $app->get(SlugMap::class)->invalidate();
        }
    }

    /** @return array{User, Role} */
    private function editor(): array
    {
        $role = new Role();
        $role->name = 'phpunit_home_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission(Permission::findOne(['name' => 'sections.edit']));
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Home Editor';
        $user->email = $role->name . '@example.test';
        $user->verified = true;
        $user->save();
        $user->addRole($role);
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return [$user, $role];
    }

    /**
     * A legacy "/" row wins the route and leaks through the template-global `page` unless a published home takes both over.
     */
    public function test_published_home_neutralizes_the_legacy_root_page(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();

        $legacy = Page::query()->where('route', '/')->fetchOne();
        $created = null;
        $page = null;
        $parked = $this->parkExistingHome();

        try {
            if ($legacy === null) {
                $legacy = $created = new Page();
                $legacy->route = '/';
                $legacy->title = 'Legacy home';
                $legacy->saveOrFail();
            }

            self::assertFalse(SectionPage::hasPublishedHome(), 'fixture must start without a published home');
            self::assertContains(
                '/',
                $this->rebuiltPageRoutes(),
                'legacy "/" owns the route while no home is published',
            );

            $service = $app->get(SectionPageService::class);
            $page = $service->create('Home');
            $rev = $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'Главная', 'slug' => 'home', 'seo' => ['description' => '']],
                    'sections' => [[
                        'id' => 'home_hero',
                        'type' => 'hero',
                        'settings' => ['title' => 'Добро пожаловать'],
                    ]],
                ],
                0,
            );
            $service->publish($page->id, $rev);

            self::assertTrue(SectionPage::hasPublishedHome());
            self::assertNotContains(
                '/',
                $this->rebuiltPageRoutes(),
                'published home must take "/" from the legacy page',
            );
            self::assertNull($this->currentLegacyPage(), 'legacy "/" page must not become the template-global page');

            $service->unpublish($page->id, $rev + 1);

            self::assertFalse(SectionPage::hasPublishedHome());
            self::assertContains('/', $this->rebuiltPageRoutes(), 'unpublishing must hand "/" back to the legacy page');
        } finally {
            if ($page !== null && isset($page->id)) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            if ($created !== null && isset($created->id)) {
                Page::query()->where('id', $created->id)->fetchOne()?->delete();
            }
            $this->restoreHome($parked);
            cache()->deleteImmediately('flute.pages.all');
            $app->get(SlugMap::class)->invalidate();
        }
    }

    /**
     * @return list<string>
     */
    private function rebuiltPageRoutes(): array
    {
        cache()->deleteImmediately('flute.pages.all');
        $this->freshPageManager();

        return array_values(array_filter(array_column((array) cache()->get('flute.pages.all', []), 'route')));
    }

    private function currentLegacyPage(): ?Page
    {
        $manager = $this->freshPageManager();
        $property = new \ReflectionProperty(PageManager::class, 'currentPage');

        return $property->getValue($manager);
    }

    private function freshPageManager(): PageManager
    {
        // Constructor-time boot is guarded by a static "already loaded" flag.
        $loaded = new \ReflectionProperty(PageManager::class, 'pagesLoaded');
        $loaded->setValue(null, false);

        return new PageManager(
            app(RouterInterface::class),
            app(FluteRequest::class),
            app(UserService::class),
            app(LoggerInterface::class),
            app(WidgetManager::class),
        );
    }

    private function body(mixed $result): string
    {
        if ($result instanceof Response) {
            return (string) $result->getContent();
        }
        if (is_object($result) && method_exists($result, 'render')) {
            return (string) $result->render();
        }

        return (string) $result;
    }

    /**
     * The test DB clones dev, which may already publish a home: park it for the test.
     * @return list<int> ids of the parked rows
     */
    private function parkExistingHome(): array
    {
        $ids = [];
        // Plain DBAL, not the ORM: a heaped entity would keep the stale 'home' slug.
        foreach (db()->select('id')->from('section_pages')->where('slug', 'home')->fetchAll() as $row) {
            $ids[] = (int) $row['id'];
        }
        if ($ids !== []) {
            db()->update('section_pages', ['slug' => 'home-phpunit-parked'])->where('slug', 'home')->run();
        }
        app(SlugMap::class)->invalidate();

        return $ids;
    }

    /** @param list<int> $ids */
    private function restoreHome(array $ids): void
    {
        foreach ($ids as $id) {
            db()->update('section_pages', ['slug' => 'home'])->where('id', $id)->run();
        }
    }
}
