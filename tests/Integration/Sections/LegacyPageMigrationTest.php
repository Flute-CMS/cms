<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\PageBlock;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Page\Controllers\PageController;
use Flute\Core\Modules\Sections\Commands\MigrateLegacyPagesCommand;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Services\LegacyBlockConverters;
use Flute\Core\Modules\Sections\Services\LegacyPageMigrationService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Legacy page converter: dry-run writes nothing, --write is idempotent by legacy_page_id, slug conflicts go to the report
 * without cutover, permissions and visibility are kept, rollback restores the legacy route without deleting the SectionPage.
 * Block order is (y, x). Rich content becomes rich-text only without block conditions or permissions; otherwise legacy-widget.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LegacyPageMigrationTest extends IntegrationTestCase
{
    /** @var list<Page> */
    private array $pages = [];

    /** @var list<SectionPage> */
    private array $sectionPages = [];

    protected function tearDown(): void
    {
        foreach ($this->pages as $page) {
            if (isset($page->id)) {
                SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne()?->delete();
            }
        }
        foreach ($this->pages as $page) {
            if (isset($page->id)) {
                Page::query()->where('id', $page->id)->fetchOne()?->delete();
            }
        }
        foreach ($this->sectionPages as $page) {
            if (isset($page->id)) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
        }
        if (function_exists('cache')) {
            cache()->deleteImmediately('flute.pages.all');
            cache()->deleteImmediately(SlugMap::CACHE_KEY);
        }
        parent::tearDown();
    }

    public function test_route_to_slug_is_deterministic(): void
    {
        self::assertSame('about', LegacyPageMigrationService::routeToSlug('/about'));
        self::assertSame('home', LegacyPageMigrationService::routeToSlug('/'));
        self::assertSame('home', LegacyPageMigrationService::routeToSlug(''));
        self::assertSame('foo-bar', LegacyPageMigrationService::routeToSlug('/foo/bar'));
        self::assertSame('foo-bar', LegacyPageMigrationService::routeToSlug('Foo/Bar'));
        self::assertSame('a-b', LegacyPageMigrationService::routeToSlug('/a--b!!'));
        self::assertNull(LegacyPageMigrationService::routeToSlug('/---'));
        self::assertNull(LegacyPageMigrationService::routeToSlug('/' . str_repeat('x', 100)));
    }

    public function test_dry_run_writes_nothing(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);

        $page = $this->makeLegacyPage('/mig-dry-' . bin2hex(random_bytes(3)), 'Dry');
        $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 0], ['content' => '<p>Hi</p>']);
        $this->addBlock($page, 'UsersOnline', ['x' => 0, 'y' => 1], ['foo' => 'bar']);

        $before = (int) db()->query('SELECT COUNT(*) AS c FROM flute_section_pages')->fetch()['c'];

        $report = $service->migrate(false);
        $row = $this->reportRow($report, $page->id);

        $after = (int) db()->query('SELECT COUNT(*) AS c FROM flute_section_pages')->fetch()['c'];
        self::assertSame($before, $after, 'dry-run не пишет строк');
        self::assertNotNull($row);
        self::assertSame('dry-run', $row['action']);
        self::assertSame(2, $row['sections']);
        self::assertSame([], $row['conflicts']);
        self::assertNotNull(Page::query()->where('id', $page->id)->fetchOne());
    }

    public function test_write_converts_and_is_idempotent(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);

        $page = $this->makeLegacyPage('/mig-main-' . bin2hex(random_bytes(3)), 'Main', 'Описание страницы');
        // document order follows (y, x), not the id
        $second = $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 5], ['content' => '<p>Second</p>']);
        $first = $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 0], ['content' => '**Bold** text']);
        $widget = $this->addBlock($page, 'UsersOnline', ['x' => 6, 'y' => 2, 'w' => 6], ['foo' => 'bar']);
        $this->addBlock($page, 'Content', ['x' => 0, 'y' => 9], []);

        $report = $service->migrate(true);
        $row = $this->reportRow($report, $page->id);
        self::assertNotNull($row);
        self::assertSame('converted', $row['action']);
        self::assertSame(SectionPage::MIGRATION_CUTOVER, $row['status']);
        self::assertSame(['Content'], $row['skipped_widgets']);

        $sp = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne();
        self::assertInstanceOf(SectionPage::class, $sp);
        self::assertSame(SectionPage::MIGRATION_CUTOVER, $sp->migrationState);
        self::assertNotNull($sp->published, 'cutover только после publish');

        $expectedSlug = LegacyPageMigrationService::routeToSlug($page->route);
        self::assertSame($expectedSlug, $sp->slug);
        self::assertSame('Описание страницы', $sp->published['meta']['seo']['description']);

        $sections = array_values($sp->published['sections']);
        self::assertCount(3, $sections);
        // (y,x): Editor(y0) → UsersOnline(y2) → Editor(y5)
        self::assertSame('rt_' . $first->id, $sections[0]['id']);
        self::assertSame('rich-text', $sections[0]['type']);
        self::assertStringContainsString('<strong>Bold</strong>', (string) $sections[0]['settings']['content']);
        self::assertSame('lw_' . $widget->id, $sections[1]['id']);
        self::assertSame('legacy-widget', $sections[1]['type']);
        self::assertSame('UsersOnline', $sections[1]['settings']['widget']);
        self::assertSame(['foo' => 'bar'], $sections[1]['settings']['settings']);
        self::assertSame('rt_' . $second->id, $sections[2]['id']);

        self::assertContains($page->id, SectionPage::cutoverLegacyPageIds());

        $beforeCount = (int) db()->query('SELECT COUNT(*) AS c FROM flute_section_pages')->fetch()['c'];
        $report2 = $service->migrate(true);
        $afterCount = (int) db()->query('SELECT COUNT(*) AS c FROM flute_section_pages')->fetch()['c'];
        self::assertSame($beforeCount, $afterCount, 'повторный --write не плодит строки');
        $row2 = $this->reportRow($report2, $page->id);
        self::assertSame('already', $row2['action']);
        $sp2 = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne();
        self::assertSame($sp->id, $sp2->id);
        self::assertSame(SectionPage::MIGRATION_CUTOVER, $sp2->migrationState);
        self::assertSame($sp->published, $sp2->published, 'документ детерминирован');
    }

    public function test_blocks_side_by_side_become_columns_and_a_long_home_fits(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);

        $page = $this->makeLegacyPage('/mig-cols-' . bin2hex(random_bytes(3)), 'Home', '');
        $left = $this->addBlock($page, 'UsersOnline', ['x' => 0, 'y' => 0, 'w' => 8, 'h' => 4], []);
        $top = $this->addBlock($page, 'UsersOnline', ['x' => 8, 'y' => 0, 'w' => 4, 'h' => 2], []);
        $under = $this->addBlock($page, 'UsersOnline', ['x' => 8, 'y' => 2, 'w' => 4, 'h' => 2], []);
        for ($y = 4; $y < 34; $y++) {
            for ($x = 0; $x < 12; $x += 6) {
                $this->addBlock($page, 'UsersOnline', ['x' => $x, 'y' => $y, 'w' => 6, 'h' => 1], []);
            }
        }

        $row = $this->reportRow($service->migrate(true), $page->id);
        self::assertSame('converted', $row['action']);

        $sp = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne();
        $sections = array_values($sp->published['sections']);
        self::assertCount(31, $sections);

        self::assertSame('layout.row', $sections[0]['type']);
        self::assertSame('70-30', $sections[0]['settings']['ratio']);
        self::assertSame('lw_' . $left->id, $sections[0]['children'][0]['id']);
        self::assertSame('layout.stack', $sections[0]['children'][1]['type']);
        self::assertSame(
            ['lw_' . $top->id, 'lw_' . $under->id],
            array_column($sections[0]['children'][1]['children'], 'id'),
        );

        self::assertSame('layout.row', $sections[1]['type']);
        self::assertSame('even', $sections[1]['settings']['ratio']);
        self::assertCount(2, $sections[1]['children']);
    }

    public function test_a_home_of_full_width_widgets_packs_into_stacks_up_to_the_limit(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);

        $page = $this->makeLegacyPage('/mig-tall-' . bin2hex(random_bytes(3)), 'Home', '');
        $blocks = [];
        for ($y = 0; $y < 55; $y++) {
            $blocks[] = $this->addBlock($page, 'UsersOnline', ['x' => 0, 'y' => $y], [])->id;
        }

        $row = $this->reportRow($service->migrate(true), $page->id);
        self::assertSame('converted', $row['action']);

        $sp = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne();
        $sections = array_values($sp->published['sections']);
        self::assertCount(DocumentNormalizer::MAX_SECTIONS, $sections);
        self::assertSame('layout.stack', $sections[0]['type']);
        self::assertCount(6, $sections[0]['children']);
        self::assertSame('lw_' . $blocks[6], $sections[1]['id']);

        $flat = [...array_column($sections[0]['children'], 'id'), ...array_column(array_slice($sections, 1), 'id')];
        self::assertSame(array_map(static fn(int $id): string => 'lw_' . $id, $blocks), $flat);
    }

    public function test_rich_content_with_conditions_or_permissions_becomes_legacy_widget(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);
        $perm = $this->ensurePermission('phpunit.mig.block');

        $page = $this->makeLegacyPage('/mig-cond-' . bin2hex(random_bytes(3)), 'Cond');
        $plain = $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 0], ['content' => '<p>Plain</p>']);
        $gated = $this->addBlock(
            $page,
            'Editor',
            ['x' => 0, 'y' => 1],
            ['content' => '<p>Secret</p>'],
            ['auth' => 'guest'],
        );
        $permed = $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 2], ['content' => '<p>Perm</p>']);
        $permed->permissions = [$perm];
        $permed->save();

        $report = $service->migrate(true);
        $row = $this->reportRow($report, $page->id);
        self::assertSame('converted', $row['action']);

        $sp = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne();
        $sections = [];
        foreach ($sp->published['sections'] as $entry) {
            $sections[$entry['id']] = $entry;
        }

        self::assertSame('rich-text', $sections['rt_' . $plain->id]['type']);

        $gatedEntry = $sections['lw_' . $gated->id];
        self::assertSame('legacy-widget', $gatedEntry['type']);
        self::assertSame('Editor', $gatedEntry['settings']['widget']);
        self::assertSame('<p>Secret</p>', $gatedEntry['settings']['settings']['content']);
        self::assertSame(['auth' => 'guest'], $gatedEntry['settings']['conditions']);

        $permedEntry = $sections['lw_' . $permed->id];
        self::assertSame('legacy-widget', $permedEntry['type']);
        self::assertSame(['phpunit.mig.block'], $permedEntry['settings']['permissions']);
    }

    public function test_page_permissions_and_visibility_are_preserved(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);
        $perm = $this->ensurePermission('phpunit.mig.page');

        $page = $this->makeLegacyPage('/mig-access-' . bin2hex(random_bytes(3)), 'Access');
        $page->visibleOnlyForLoggedIn = true;
        $page->addPermission($perm);
        $page->save();
        $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 0], ['content' => '<p>x</p>']);

        $service->migrate(true);

        $sp = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne();
        self::assertTrue($sp->visibleOnlyForLoggedIn);
        self::assertFalse($sp->visibleOnlyForGuests);
        self::assertSame(['phpunit.mig.page'], $sp->permissions);
    }

    public function test_slug_conflicts_are_reported_without_cutover(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);

        $takenSlug = 'mig-taken-' . bin2hex(random_bytes(3));
        $owner = new SectionPage();
        $owner->name = 'Owner';
        $owner->slug = $takenSlug;
        $owner->draft = [
            'version' => 1,
            'meta' => ['title' => 'O', 'slug' => $takenSlug, 'seo' => ['description' => '']],
            'sections' => [],
        ];
        $owner->saveOrFail();
        $this->sectionPages[] = $owner;

        $conflicted = $this->makeLegacyPage('/' . $takenSlug, 'Conflicted');
        $this->addBlock($conflicted, 'Editor', ['x' => 0, 'y' => 0], ['content' => '<p>x</p>']);

        // conflict 2: a system reservation (the legacy /login route is dead by itself)
        $reserved = $this->makeLegacyPage('/login', 'Reserved');
        $this->addBlock($reserved, 'Editor', ['x' => 0, 'y' => 0], ['content' => '<p>x</p>']);

        $report = $service->migrate(true);

        $rowTaken = $this->reportRow($report, $conflicted->id);
        self::assertSame('conflict', $rowTaken['action']);
        self::assertContains('slug_taken', $rowTaken['conflicts']);
        self::assertNull(
            SectionPage::query()->where('legacy_page_id', $conflicted->id)->fetchOne(),
            'конфликтная страница не конвертируется',
        );

        $rowReserved = $this->reportRow($report, $reserved->id);
        self::assertSame('conflict', $rowReserved['action']);
        self::assertContains('slug_reserved', $rowReserved['conflicts']);
        self::assertNull(SectionPage::query()->where('legacy_page_id', $reserved->id)->fetchOne());

        self::assertNotNull(Page::query()->where('id', $conflicted->id)->fetchOne());
        // Only this test's pages: flute_test is a clone of the dev DB and may hold other cut-over pages.
        self::assertNotContains($conflicted->id, SectionPage::cutoverLegacyPageIds());
        self::assertNotContains($reserved->id, SectionPage::cutoverLegacyPageIds());
    }

    public function test_editor_saved_per_language_gives_the_default_language(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        config()->set('lang.locale', 'ru');
        $texts = ['en' => '<p>Season</p>', 'ru' => '<p>Сезон</p>'];
        $page = $this->makeLegacyPage('/mig-lang-' . bin2hex(random_bytes(3)), 'Lang');
        $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 0], ['content' => json_encode($texts)]);
        $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 1], ['content' => $texts]);
        $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 2], ['content' => json_encode(['en' => '<p>Only</p>'])]);

        $app->get(LegacyPageMigrationService::class)->migrate(true, $page->id);

        $sections = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne()->published['sections'];
        self::assertSame(
            ['<p>Сезон</p>', '<p>Сезон</p>', '<p>Only</p>'],
            array_map(static fn(array $section): string => trim($section['settings']['content']), $sections),
        );
    }

    public function test_missing_widget_is_reported_and_still_converted(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);

        $page = $this->makeLegacyPage('/mig-missing-' . bin2hex(random_bytes(3)), 'Missing');
        $block = $this->addBlock($page, 'NoSuchWidget', ['x' => 0, 'y' => 0], ['a' => 'b']);

        $report = $service->migrate(true);
        $row = $this->reportRow($report, $page->id);
        self::assertSame('converted', $row['action']);
        self::assertSame(['NoSuchWidget'], $row['missing_widgets']);

        $sp = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne();
        $entry = $sp->published['sections'][0];
        self::assertSame('legacy-widget', $entry['type']);
        self::assertSame('NoSuchWidget', $entry['settings']['widget']);
        self::assertSame('lw_' . $block->id, $entry['id']);
    }

    public function test_registered_converter_turns_widget_into_native_section(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(LegacyBlockConverters::class)->register('example.widget', static fn(array $settings): ?array => (
            ( $settings['question'] ?? '' ) === ''
                ? null
                : [
                    'type' => 'faq',
                    'settings' => ['items' => [['question' => $settings['question'], 'answer' => $settings['answer']]]],
                ]
        ));
        $service = $app->get(LegacyPageMigrationService::class);

        $page = $this->makeLegacyPage('/mig-conv-' . bin2hex(random_bytes(3)), 'Converted');
        $converted = $this->addBlock(
            $page,
            'example.widget',
            ['x' => 0, 'y' => 0],
            [
                'question' => 'Is it free?',
                'answer' => 'Yes.',
            ],
        );
        $declined = $this->addBlock($page, 'example.widget', ['x' => 0, 'y' => 1], ['question' => '']);
        $gated = $this->addBlock(
            $page,
            'example.widget',
            ['x' => 0, 'y' => 2],
            ['question' => 'Hidden?', 'answer' => 'Yes.'],
            ['auth' => true],
        );

        $row = $this->reportRow($service->migrate(true), $page->id);
        self::assertSame('converted', $row['action']);

        $sections = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne()->published['sections'];
        self::assertSame(['faq', 'cv_' . $converted->id], [$sections[0]['type'], $sections[0]['id']]);
        self::assertSame([['question' => 'Is it free?', 'answer' => 'Yes.']], $sections[0]['settings']['items']);
        self::assertSame(['legacy-widget', 'lw_' . $declined->id], [$sections[1]['type'], $sections[1]['id']]);
        self::assertSame(['legacy-widget', 'lw_' . $gated->id], [$sections[2]['type'], $sections[2]['id']]);
    }

    public function test_rollback_restores_legacy_route_without_deleting_section_page(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);

        $page = $this->makeLegacyPage('/mig-rollback-' . bin2hex(random_bytes(3)), 'Rollback');
        $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 0], ['content' => '<p>x</p>']);

        $service->migrate(true);
        $sp = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne();
        self::assertContains($page->id, SectionPage::cutoverLegacyPageIds());

        $result = $service->rollback($page->id);
        self::assertSame('rolled_back', $result['action']);

        $after = SectionPage::query()->where('id', $sp->id)->fetchOne();
        self::assertNotNull($after, 'SectionPage НЕ удаляется при rollback');
        self::assertSame(SectionPage::MIGRATION_ROLLED_BACK, $after->migrationState);
        self::assertNull($after->published, 'section-роут выключен (unpublish)');
        self::assertNull($after->slug);
        self::assertNotContains($page->id, SectionPage::cutoverLegacyPageIds(), 'legacy-роут снова активен');

        $again = $service->rollback($page->id);
        self::assertSame('already_rolled_back', $again['action']);
        self::assertNotNull(SectionPage::query()->where('id', $sp->id)->fetchOne());

        // --write after a rollback does not undo the operator's rollback
        $report = $service->migrate(true);
        $row = $this->reportRow($report, $page->id);
        self::assertSame('rolled_back_skip', $row['action']);
        self::assertSame(
            SectionPage::MIGRATION_ROLLED_BACK,
            SectionPage::query()->where('id', $sp->id)->fetchOne()->migrationState,
        );

        // rolling back a migration that does not exist is a safe no-op
        $nothing = $service->rollback(999999);
        self::assertSame('nothing', $nothing['action']);
    }

    public function test_cutover_works_when_legacy_route_is_already_registered(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);

        // Publish must skip the page's own legacy route, or its slug reads as reserved.
        $route = '/mig-live-' . bin2hex(random_bytes(3));
        $app->get(RouterInterface::class)->get($route, [PageController::class, 'index']);
        self::assertTrue($app->get(RouterInterface::class)->hasRoute($route, 'GET'));

        $page = $this->makeLegacyPage($route, 'Live');
        $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 0], ['content' => '<p>live</p>']);

        $report = $service->migrate(true);
        $row = $this->reportRow($report, $page->id);
        self::assertSame('converted', $row['action'], 'собственный legacy-роут не должен блокировать cutover');
        self::assertSame(SectionPage::MIGRATION_CUTOVER, $row['status']);

        $sp = SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne();
        self::assertSame(SectionPage::MIGRATION_CUTOVER, $sp->migrationState);
        self::assertContains($page->id, SectionPage::cutoverLegacyPageIds());

        // rollback works with the route taken too
        $result = $service->rollback($page->id);
        self::assertSame('rolled_back', $result['action']);
    }

    public function test_a_page_framing_a_module_route_stays_legacy(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);

        $route = '/mig-module-' . bin2hex(random_bytes(3));
        $app->get(RouterInterface::class)->get($route, static fn() => 'module page');

        $page = $this->makeLegacyPage($route, 'Module');
        $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 0], ['content' => '<p>above</p>']);
        $this->addBlock($page, 'Content', ['x' => 0, 'y' => 1], []);

        $row = $this->reportRow($service->migrate(true), $page->id);
        self::assertSame('conflict', $row['action']);
        self::assertContains(LegacyPageMigrationService::CONFLICT_MODULE_ROUTE, $row['conflicts']);
        self::assertNull(SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne());
    }

    public function test_the_home_route_is_never_a_module_route(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(RouterInterface::class)->get('/', static fn() => 'home');
        $service = $app->get(LegacyPageMigrationService::class);

        $page = Page::findOne(['route' => '/']) ?? $this->makeLegacyPage('/', 'Home');
        $row = $this->reportRow($service->migrate(false, $page->id), $page->id);

        self::assertNotContains(LegacyPageMigrationService::CONFLICT_MODULE_ROUTE, $row['conflicts']);
    }

    public function test_command_dry_run_by_default_and_rollback_option(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(LegacyPageMigrationService::class);

        $page = $this->makeLegacyPage('/mig-cmd-' . bin2hex(random_bytes(3)), 'Cmd');
        $this->addBlock($page, 'Editor', ['x' => 0, 'y' => 0], ['content' => '<p>x</p>']);

        $before = (int) db()->query('SELECT COUNT(*) AS c FROM flute_section_pages')->fetch()['c'];
        $tester = new CommandTester(new MigrateLegacyPagesCommand($service));
        self::assertSame(0, $tester->execute([]));
        $after = (int) db()->query('SELECT COUNT(*) AS c FROM flute_section_pages')->fetch()['c'];
        self::assertSame($before, $after, 'команда по умолчанию — dry-run');
        self::assertStringContainsString('dry-run', $tester->getDisplay());

        // explicit --write through the --page scope
        $testerWrite = new CommandTester(new MigrateLegacyPagesCommand($service));
        self::assertSame(0, $testerWrite->execute(['--write' => true, '--page' => (string) $page->id]));
        self::assertNotNull(SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne());

        // --rollback=<legacyPageId>
        $testerRollback = new CommandTester(new MigrateLegacyPagesCommand($service));
        self::assertSame(0, $testerRollback->execute(['--rollback' => (string) $page->id]));
        self::assertSame(
            SectionPage::MIGRATION_ROLLED_BACK,
            SectionPage::query()->where('legacy_page_id', $page->id)->fetchOne()->migrationState,
        );
    }

    private function makeLegacyPage(string $route, string $title, ?string $description = null): Page
    {
        $page = new Page();
        $page->route = $route;
        $page->title = $title;
        $page->description = $description;
        $page->saveOrFail();
        $this->pages[] = $page;

        return $page;
    }

    private function addBlock(
        Page $page,
        string $widget,
        array $gridstack,
        array $settings,
        ?array $conditions = null,
    ): PageBlock {
        $block = new PageBlock();
        $block->page = $page;
        $block->widget = $widget;
        $block->gridstack = (string) json_encode($gridstack + ['x' => 0, 'y' => 0, 'w' => 12, 'h' => 1]);
        $block->settings = (string) json_encode($settings);
        $block->conditions = $conditions === null ? null : (string) json_encode($conditions);
        $block->saveOrFail();

        return $block;
    }

    private function ensurePermission(string $name): Permission
    {
        $existing = Permission::findOne(['name' => $name]);
        if ($existing instanceof Permission) {
            return $existing;
        }

        $permission = new Permission();
        $permission->name = $name;
        $permission->desc = $name;
        $permission->saveOrFail();

        return $permission;
    }

    /** @return array<string, mixed>|null */
    private function reportRow(array $report, int $legacyId): ?array
    {
        foreach ($report as $row) {
            if (( $row['legacy_id'] ?? null ) === $legacyId) {
                return $row;
            }
        }

        return null;
    }
}
