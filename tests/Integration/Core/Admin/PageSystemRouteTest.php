<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Pages\Handlers\SavePageAction;
use Flute\Admin\Packages\Pages\Handlers\UpdatePageAction;
use Flute\Admin\Packages\Pages\Queries\PageListQuery;
use Flute\Admin\Packages\Pages\Support\SitePages;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PageSystemRouteTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return ['audit_logs'];
    }

    public function test_a_page_is_refused_an_address_the_site_answers_itself(): void
    {
        $this->bootApp('/admin');
        $slug = 'zz-phpunit-' . bin2hex(random_bytes(3));
        app(ReservedSlugRegistry::class)->register($slug);
        app(RouterInterface::class)->get("/{$slug}/routed", static fn(): string => 'routed');
        $free = "/zz-phpunit-page-{$slug}";
        $save = static fn(string $route): bool => ( new SavePageAction() )(
            new PageContext(['route' => $route, 'title' => 'PHPUnit page'], [], static fn(): bool => true),
        )->isOk();

        try {
            self::assertFalse($save('/admin/phpunit'));
            self::assertFalse($save('/api/phpunit'));
            self::assertFalse($save("/{$slug}/unrouted"), 'a reserved slug no route answers on');
            self::assertNull(Page::findOne(['route' => "/{$slug}/unrouted"]));
            self::assertFalse($save("/{$slug}/routed"), 'a routed address asks before it is retitled');
            self::assertTrue($save("/{$slug}/routed"), 'a page gives a routed address its title and SEO');
            $page = Page::findOne(['route' => "/{$slug}/routed"]);
            self::assertNotNull($page);
            $update = static fn(string $route): bool => ( new UpdatePageAction() )(
                new PageContext(
                    ['id' => $page->id, 'route' => $route, 'title' => 'PHPUnit page'],
                    [],
                    static fn(): bool => true,
                ),
            )->isOk();
            self::assertFalse($update('//admin'), 'a doubled slash is the same address');
            self::assertFalse($update('//api/phpunit'));
            self::assertTrue($update('/' . $free), 'a free address with a doubled slash is saved');
            self::assertNotNull(Page::findOne(['route' => $free]));
            self::assertFalse(
                app(\Flute\Admin\Packages\Pages\Services\AdminPagesService::class)->isSystemRoute('/login'),
                'the login page takes a title and SEO from a page on its address',
            );
        } finally {
            foreach (["/{$slug}/routed", $free] as $route) {
                Page::findOne(['route' => $route])?->delete();
            }
        }
    }

    public function test_a_new_address_becomes_a_published_page_of_the_site_with_its_text(): void
    {
        $app = $this->bootApp('/admin');
        $slug = 'zz-phpunit-' . bin2hex(random_bytes(3));
        $save = static fn(array $input, bool $studio = true): ActionResult => ( new SavePageAction() )(
            new PageContext(
                $input,
                [],
                static fn(array $permissions): bool => $studio || !in_array(EditTarget::PERMISSION, $permissions, true),
            ),
        );

        try {
            self::assertFalse(
                $save(['title' => 'PHPUnit', 'route' => "/{$slug}", 'content' => '<p>x</p>'], false)->isOk(),
                'without the right to edit the site nothing is written',
            );
            self::assertNull(self::sitePage($slug));
            self::assertFalse($save(['title' => 'PHPUnit', 'route' => "/{$slug}/deep"])->isOk());

            $text = '<p>PHPUnit rules <strong>bold</strong></p><script>alert(1)</script>';
            self::assertTrue(
                $save(['title' => 'PHPUnit', 'route' => "/{$slug}", 'content' => $text, 'in_menu' => '1'])->isOk(),
            );
            $page = self::sitePage($slug);
            self::assertNotNull($page);
            self::assertNotNull($page->published, 'a page with text is published at once');
            self::assertNull(Page::findOne(['route' => "/{$slug}"]));
            self::assertNotNull(NavbarItem::findOne(['url' => "/{$slug}"]));

            $request = FluteRequest::create("/{$slug}", 'GET');
            $app->bind(FluteRequest::class, $request);
            $response = $app->get(RouterInterface::class)->dispatch($request);
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('<strong>bold</strong>', (string) $response->getContent());
            self::assertStringNotContainsString('<script>alert(1)', (string) $response->getContent());

            self::assertFalse($save(['title' => 'Again', 'route' => "/{$slug}"])->isOk(), 'the address is taken');

            $draft = $slug . '-draft';
            $result = $save(['title' => 'PHPUnit draft', 'route' => "/{$draft}", 'content' => '<p> </p>']);
            self::assertTrue($result->isOk());
            self::assertStringContainsString($draft, (string) $result->getRedirect(), 'an empty page opens in Studio');
            self::assertNull(self::sitePage($draft)?->published);

            $rows = ( new PageListQuery() )->paginate(TableState::fromQuery(
                ['pages-table_q' => $slug, 'pages-table_sort' => 'title', 'pages-table_dir' => 'asc'],
                'pages-table',
                ['title'],
            ))['rows'];
            self::assertSame(["/{$slug}", "/{$draft}"], array_column($rows, 'route'));
            self::assertSame([true, false], array_column($rows, 'published'));
            $pages = app(SitePages::class);
            foreach ($rows as $row) {
                self::assertTrue($pages->delete((int) PageListQuery::siteId($row['id'])));
            }
            self::assertNull(self::sitePage($slug));
            self::assertNull(NavbarItem::findOne(['url' => "/{$slug}"]));
        } finally {
            NavbarItem::findOne(['url' => "/{$slug}"])?->delete();
            foreach (SectionPage::query()->where('name', 'like', 'PHPUnit%')->fetchAll() as $left) {
                $left->delete();
            }
            app(SlugMap::class)->invalidate();
        }
    }

    private static function sitePage(string $slug): ?SectionPage
    {
        foreach (SectionPage::query()->where('name', 'like', 'PHPUnit%')->fetchAll() as $page) {
            if (( $page->slug ?? $page->draft['meta']['slug'] ?? null ) === $slug) {
                return $page;
            }
        }

        return null;
    }
}
