<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\MainSettings\Handlers\SaveSectionAction;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\App;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Database\Entities\FooterItem;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\Redirect;
use Flute\Core\Events\RoutingFinishedEvent;
use Flute\Core\Listeners\RedirectsListener;
use Flute\Core\Router\CompiledRouteDumper;
use Flute\Core\Router\Router;
use Flute\Core\Router\SectionAddress;
use Flute\Core\Runtime\RequestScope;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Sitemap\SitemapService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Integration\Core\Fixtures\SectionAddressForumController;
use Flute\Tests\Integration\Core\Fixtures\SectionAddressShopController;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Matcher\Dumper\CompiledUrlMatcherDumper;
use Symfony\Component\Routing\RouteCollection;

/** The address of a section is a site setting: routes, links and old addresses follow it. */
#[Group('solo')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionAddressTest extends IntegrationTestCase
{
    private App $app;

    private Router $router;

    private string $stale = '';

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            foreach ([NavbarItem::class, FooterItem::class] as $entity) {
                foreach ($entity::query()->where('title', 'zz-section-address')->fetchAll() as $item) {
                    $item->delete();
                }
            }
            foreach (Redirect::query()->where('fromUrl', 'like', '/zz-%')->fetchAll() as $rule) {
                $rule->delete();
            }
        }
        // Whatever a save of this test wrote lies in the worker's own directory; it goes even when the test failed.
        array_map('unlink', glob((string) getenv('CONFIG_WRITE_DIRECTORY') . '/zz*.php') ?: []);
        self::assertSame([], glob(BASE_PATH . 'config/zz*.php') ?: [], 'the test wrote into the repository config/');
        CompiledRouteDumper::$directory = null;
        unset($GLOBALS['zz_section_address_production']);
        if ($this->stale !== '') {
            array_map('unlink', glob($this->stale . '/*') ?: []);
            rmdir($this->stale);
        }

        parent::tearDown();
    }

    public function test_routes_answer_at_the_default_address_until_the_setting_is_saved(): void
    {
        $this->boot();

        self::assertSame('/zz-shop', route('zzshop.index'));
        self::assertSame('/zz-shop/cart/5', route('zzshop.cart', ['id' => 5]));
        self::assertSame('cart 5', $this->get('/zz-shop/cart/5')->getContent());
        // Modules installed beside the core declare sections of their own.
        self::assertSame(
            ['zzshop.slug' => 'zz-shop', 'zzforum.slug' => 'zz-forum'],
            array_filter(
                $this->router->sectionAddresses(),
                static fn(string $key): bool => str_starts_with($key, 'zz'),
                ARRAY_FILTER_USE_KEY,
            ),
        );
    }

    public function test_a_request_that_starts_after_the_change_registers_the_new_address(): void
    {
        $this->boot(static fn() => app(ConfigurationService::class)->set('zzshop.slug', 'zz-store'));

        self::assertSame('/zz-store/cart/5', route('zzshop.cart', ['id' => 5]));
        self::assertSame('cart 5', $this->get('/zz-store/cart/5')->getContent());
        self::assertSame('/zz-forum/topic/1', route('zzforum.topic', ['id' => 1]));
    }

    public function test_a_value_that_cannot_be_an_address_leaves_the_default(): void
    {
        $this->boot(static fn() => app(ConfigurationService::class)->set('zzshop.slug', '../admin'));

        self::assertSame('/zz-shop', route('zzshop.index'));
    }

    public function test_saving_moves_the_section_for_the_next_request_of_a_resident_worker(): void
    {
        define('FLUTE_WORKER', true);
        $this->boot();
        $scope = new RequestScope();
        $nextRequest = fn() => ( new \ReflectionMethod(RequestScope::class, 'forgetWhatTheRequestBuilt') )->invoke(
            $scope,
            $this->app->getContainer(),
        );
        $nextRequest();
        $compiled = $this->compiledRoutes();
        SectionAddress::follows('zzshop.rules_url');
        SectionAddress::follows('zzforum.rules_url');
        app(ConfigurationService::class)->set('zzshop.rules_url', '/zz-shop/rules#pay');
        app(ConfigurationService::class)->set('zzforum.rules_url', '/zz-shopping');

        $this->save(['shop' => ' Zz-Store/ ']);

        self::assertSame('zz-store', config('zzshop.slug'));
        self::assertFileDoesNotExist($compiled, 'the compiled matcher still knows the old address');
        self::assertSame('/zz-store/rules#pay', config('zzshop.rules_url'), 'a link setting follows the section');
        self::assertSame('/zz-shopping', config('zzforum.rules_url'), 'a link elsewhere stays');

        $nextRequest();

        self::assertSame('/zz-store/cart/5', route('zzshop.cart', ['id' => 5]));
        self::assertSame('cart 5', $this->get('/zz-store/cart/5')->getContent());
        self::assertTrue($this->router->hasRoute('/zz-store/cart/{id}', 'GET'));
        self::assertFalse($this->router->hasRoute('/zz-shop/cart/{id}', 'GET'));
        self::assertSame('/zz-forum/topic/1', route('zzforum.topic', ['id' => 1]), 'another section moved along');
        self::assertSame('topic 1', $this->get('/zz-forum/topic/1')->getContent());

        // A request registers its own routes; the one after it starts from the moved table again.
        $this->router->get('/zz-one-request', static fn(): string => 'x');
        $nextRequest();
        self::assertSame('/zz-store', route('zzshop.index'));

        $old = $this->get('/zz-shop/cart/5?b=2&a=1');
        self::assertSame(301, $old->getStatusCode());
        self::assertSame('/zz-store/cart/5?b=2&a=1', $old->headers->get('Location'));
    }

    public function test_the_old_address_leads_to_the_new_one_with_the_path_and_the_query(): void
    {
        $this->boot();
        $this->save(['shop' => 'zz-store']);

        foreach ([
            '/zz-shop' => '/zz-store',
            '/zz-shop/' => '/zz-store/',
            '/zz-shop/cart/5?b=2&a=1' => '/zz-store/cart/5?b=2&a=1',
            '/zz-shop/no/such/page?x=%D0%B0' => '/zz-store/no/such/page?x=%D0%B0',
        ] as $from => $to) {
            $response = $this->get($from);
            self::assertSame(301, $response->getStatusCode(), $from);
            self::assertSame($to, $response->headers->get('Location'), $from);
        }

        self::assertSame(301, $this->get('/zz-shop/cart/5', 'HEAD')->getStatusCode());
        self::assertSame(
            404,
            $this->get('/zz-shop/cart/5', 'POST')->getStatusCode(),
            'a form is not replayed elsewhere',
        );
        self::assertSame(404, $this->get('/zz-shopping')->getStatusCode(), 'only the whole first segment counts');
        self::assertSame(
            404,
            $this->get('/zz-store/no/such/page')->getStatusCode(),
            'the present address leads nowhere else',
        );
    }

    public function test_returning_to_an_old_address_ends_its_redirect_and_no_chain_is_left(): void
    {
        $this->boot();
        $this->save(['shop' => 'zz-store']);
        $this->save(['shop' => 'zz-market']);

        self::assertSame(['zz-shop', 'zz-store'], config('zzshop.slug_former'));
        self::assertSame('/zz-market/cart/1', $this->get('/zz-shop/cart/1')->headers->get('Location'), 'one hop');
        self::assertSame('/zz-market/cart/1', $this->get('/zz-store/cart/1')->headers->get('Location'));

        $this->save(['shop' => 'zz-shop']);

        self::assertSame(['zz-store', 'zz-market'], config('zzshop.slug_former'));
        self::assertSame('cart 1', $this->get('/zz-shop/cart/1')->getContent());
        self::assertSame(404, $this->get('/zz-shop/no-such')->getStatusCode(), 'the address in use is not redirected');
        self::assertSame('/zz-shop/cart/1', $this->get('/zz-market/cart/1')->headers->get('Location'));
    }

    public function test_two_sections_keep_their_own_addresses_and_histories(): void
    {
        $this->boot();
        $this->save(['shop' => 'zz-store', 'forum' => 'zz-board']);

        self::assertSame('/zz-store/cart/1', $this->get('/zz-shop/cart/1')->headers->get('Location'));
        self::assertSame('/zz-board/topic/1', $this->get('/zz-forum/topic/1')->headers->get('Location'));
        self::assertSame(['zz-shop'], config('zzshop.slug_former'));
        self::assertSame(['zz-forum'], config('zzforum.slug_former'));

        // The forum takes the address the shop left: it is the forum's now, not a way to the shop.
        $this->save(['forum' => 'zz-shop']);

        self::assertSame([], config('zzshop.slug_former'));
        self::assertSame('topic 1', $this->get('/zz-shop/topic/1')->getContent());
        self::assertSame(404, $this->get('/zz-shop/cart/1')->getStatusCode());
        self::assertSame('cart 1', $this->get('/zz-store/cart/1')->getContent());
    }

    public function test_an_address_in_use_or_reserved_is_refused_at_its_field(): void
    {
        $this->boot();
        $this->router->get('/zz-page', static fn(): string => 'a page of the site');
        $this->rule('/zz-rule', '/elsewhere');
        $refused = fn(array $posted): array => ( new SettingsPersister() )->refusedAddresses(
            $this->definitions(),
            $posted,
        );

        self::assertSame([], $refused(['shop' => 'zz-shop', 'forum' => 'zz-forum']), 'its own address is not taken');
        self::assertSame([], $refused(['shop' => '', 'forum' => 'ZZ-Board']), 'empty is the default, case is folded');

        foreach (['zz-forum', 'zz-page', 'zz-rule', 'profile'] as $taken) {
            self::assertSame(
                ['shop' => str_replace(':address', '/' . $taken, __('validator.address.taken'))],
                $refused(['shop' => $taken]),
                $taken,
            );
        }
        foreach (['admin', 'api', 'wire', 'staff', 'assets'] as $reserved) {
            self::assertSame(
                ['shop' => str_replace(':address', '/' . $reserved, __('validator.address.reserved'))],
                $refused(['shop' => $reserved]),
                $reserved,
            );
        }
        foreach (['мой-раздел', 'a/b', 'two words', '-lead', str_repeat('a', 33), '{id}', '_dev'] as $invalid) {
            self::assertArrayHasKey('shop', $refused(['shop' => $invalid]), $invalid);
        }
        self::assertSame(['forum'], array_keys($refused(['shop' => 'zz-same', 'forum' => 'zz-same'])));

        // What the form refused is not stored by a caller that skipped the check either.
        $this->save(['shop' => 'admin', 'forum' => 'zz-page']);
        self::assertSame('zz-shop', config('zzshop.slug'));
        self::assertSame('zz-forum', config('zzforum.slug'));
        self::assertSame('/zz-shop', route('zzshop.index'));
    }

    public function test_the_address_of_a_section_that_is_not_loaded_is_free(): void
    {
        $this->boot(null, [SectionAddressShopController::class]);

        self::assertNull(SectionAddress::refusal('zzshop.slug', 'zz-forum'));
        $this->save(['shop' => 'zz-forum']);

        self::assertSame('cart 1', $this->get('/zz-forum/cart/1')->getContent());
    }

    public function test_a_compiled_matcher_is_read_only_by_the_table_it_was_built_from(): void
    {
        $this->boot();
        $older = $this->compiledRoutes();
        $GLOBALS['zz_section_address_production'] = true;

        self::assertSame('cart 5', $this->get('/zz-shop/cart/5')->getContent());
        SWRQueue::run();
        $before = CompiledRouteDumper::file('front', $this->frontTable());
        self::assertFileExists($before, 'the first request leaves the compiled matcher of its table');
        $late = (string) file_get_contents($before);

        // The file is what answers: an address only it knows opens the page.
        $probe = clone $this->frontTable();
        $probe->add('zzshop.index', ( clone $this->router->getRoutes()->get('zzshop.index') )->setPath('/zz-probe'), 1);
        file_put_contents($before, ( new CompiledUrlMatcherDumper($probe) )->dump());
        self::assertSame('shop', $this->get('/zz-probe')->getContent());

        $this->save(['shop' => 'zz-store']);

        self::assertFileDoesNotExist($before);
        self::assertFileDoesNotExist($older);
        $after = CompiledRouteDumper::file('front', $this->frontTable());
        self::assertNotSame($before, $after, 'the moved table reads another file');

        // A request that began before the change writes its table when it ends, after the files were dropped.
        file_put_contents($before, $late);

        $old = $this->get('/zz-shop/cart/5');
        self::assertSame(301, $old->getStatusCode(), 'the late file of the old table answered');
        self::assertSame('/zz-store/cart/5', $old->headers->get('Location'));
        self::assertSame('cart 5', $this->get('/zz-store/cart/5')->getContent());
    }

    public function test_the_settings_form_refuses_a_taken_address_and_moves_the_section_on_a_free_one(): void
    {
        $this->boot();
        app(SettingsRegistry::class)
            ->addSection(SettingsSection::make('zz-addresses'))
            ->add(...array_map(static fn(SettingDefinition $definition): SettingDefinition => $definition->section(
                'zz-addresses',
            ), $this->definitions()));
        $submit = static fn(array $posted): ActionResult => ( new SaveSectionAction() )(PageContext::permissive([
            '_section' => 'zz-addresses',
        ] + $posted));

        foreach (['admin', 'api', 'assets', 'profile', 'zz-forum', 'not an address'] as $refused) {
            self::assertFalse($submit(['shop' => $refused, 'forum' => ''])->isOk(), $refused);
            self::assertSame('/zz-shop', route('zzshop.index'), $refused);
        }

        self::assertTrue($submit(['shop' => 'zz-store', 'forum' => ''])->isOk());
        self::assertSame('/zz-store/cart/3', route('zzshop.cart', ['id' => 3]));
        self::assertSame('cart 3', $this->get('/zz-store/cart/3')->getContent());
        self::assertSame(301, $this->get('/zz-shop/cart/3')->getStatusCode());

        self::assertTrue($submit(['shop' => '', 'forum' => ''])->isOk(), 'emptied is the default address again');
        self::assertSame('/zz-shop', route('zzshop.index'));
        self::assertSame('/zz-shop/cart/3', $this->get('/zz-store/cart/3')->headers->get('Location'));
    }

    public function test_menu_links_and_redirect_rules_follow_the_section(): void
    {
        $this->boot();
        $inside = $this->menuItem('/zz-shop/cart/1');
        $index = $this->menuItem('/zz-shop');
        $other = $this->menuItem('/zz-shopping');
        $footer = new FooterItem();
        $footer->title = 'zz-section-address';
        $footer->url = '/zz-shop/cart/2';
        $footer->save();
        $sitemap = fn(): array => array_column(
            iterator_to_array(app(SitemapService::class)->routeUrls($this->router->getRoutes()), false),
            'loc',
        );
        self::assertContains('/zz-shop', $sitemap());
        $into = $this->rule('/zz-legacy', '/zz-shop/cart/7');
        $back = $this->rule('/zz-store/cart/9', '/zz-shop/cart/9');

        $this->save(['shop' => 'zz-store']);

        self::assertSame('/zz-store/cart/1', NavbarItem::findByPK($inside)->url);
        self::assertSame('/zz-store', NavbarItem::findByPK($index)->url);
        self::assertSame('/zz-shopping', NavbarItem::findByPK($other)->url);
        self::assertSame('/zz-store/cart/2', FooterItem::findByPK($footer->id)->url);
        self::assertContains('/zz-store', $sitemap());
        self::assertNotContains('/zz-shop', $sitemap());
        self::assertSame('/zz-store/cart/7', Redirect::findByPK($into)->toUrl, 'no second hop through the old address');
        self::assertNull(Redirect::findByPK($back), 'a rule that would lead to itself is gone');
    }

    public function test_a_redirect_rule_on_a_live_page_answers_with_the_redirect_alone(): void
    {
        $this->boot();
        // The listener is registered on the web only; a test runs in the CLI.
        events()->addListener(RoutingFinishedEvent::NAME, [RedirectsListener::class, 'onRoutingFinished']);
        $this->rule('/zz-shop/cart/4', '/zz-elsewhere');

        $response = $this->get('/zz-shop/cart/4');

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/zz-elsewhere', $response->headers->get('Location'));
        self::assertStringNotContainsString('cart 4', (string) $response->getContent());
    }

    public function test_a_redirect_rule_typed_in_cyrillic_answers_the_percent_encoded_request(): void
    {
        $this->boot();
        events()->addListener(RoutingFinishedEvent::NAME, [RedirectsListener::class, 'onRoutingFinished']);
        $this->rule('/zz-shop/cart/4?tag=новости', '/zz-elsewhere');

        $response = $this->get('/zz-shop/cart/4?tag=' . rawurlencode('новости'));

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/zz-elsewhere', $response->headers->get('Location'));
    }

    public function test_an_encoded_delimiter_in_the_request_does_not_match_a_rule_with_that_delimiter(): void
    {
        $this->boot();
        events()->addListener(RoutingFinishedEvent::NAME, [RedirectsListener::class, 'onRoutingFinished']);
        $this->rule('/zz-shop/cart/4?q=a&sort=b', '/zz-elsewhere');

        self::assertSame(302, $this->get('/zz-shop/cart/4?q=a&sort=b')->getStatusCode());
        self::assertNotSame(302, $this->get('/zz-shop/cart/4?q=a%26sort=b')->getStatusCode(), 'one value a&sort=b');
        self::assertNotSame(302, $this->get('/zz-shop/cart/4%3Fq=a%26sort=b')->getStatusCode(), 'no query at all');
    }

    /** @param list<class-string>|null $controllers */
    private function boot(?callable $before = null, ?array $controllers = null): void
    {
        $this->app = $this->bootApp('/');
        // Nothing of this test reaches config/: a config with an object in it is never written to disk.
        app(ConfigurationService::class)->set('zzshop.memory', new \stdClass());
        app(ConfigurationService::class)->set('zzforum.memory', new \stdClass());
        if ($before !== null) {
            $before();
        }

        $this->router = $this->app->getContainer()->get(Router::class);
        foreach ($controllers ?? [
            SectionAddressShopController::class,
            SectionAddressForumController::class,
        ] as $class) {
            $this->router->registerAttributeRoutesFromClass($class);
        }
    }

    /** @return list<SettingDefinition> */
    private function definitions(): array
    {
        return [
            SettingDefinition::make('zzshop.slug')->input('shop')->address('zz-shop'),
            SettingDefinition::make('zzforum.slug')->input('forum')->address('zz-forum'),
        ];
    }

    /** @param array<string, string> $posted */
    private function save(array $posted): void
    {
        ( new SettingsPersister() )->persist($this->definitions(), $posted);
    }

    private function get(string $uri, string $method = 'GET'): Response
    {
        $request = FluteRequest::create($uri, $method);
        $this->app->bind(FluteRequest::class, $request);

        return $this->router->dispatch($request);
    }

    private function compiledRoutes(): string
    {
        $this->stale = sys_get_temp_dir() . '/zz-section-address-' . bin2hex(random_bytes(4));
        mkdir($this->stale);
        CompiledRouteDumper::$directory = $this->stale;
        file_put_contents($this->stale . '/routes_compiled_front_older.php', '<?php return null;');

        return $this->stale . '/routes_compiled_front_older.php';
    }

    private function frontTable(): RouteCollection
    {
        return ( new \ReflectionProperty(Router::class, 'frontCompilableRoutes') )->getValue($this->router);
    }

    private function menuItem(string $url): int
    {
        $item = new NavbarItem();
        $item->title = 'zz-section-address';
        $item->url = $url;
        $item->save();

        return $item->id;
    }

    private function rule(string $from, string $to): int
    {
        $rule = new Redirect($from, $to);
        $rule->save();
        cache()->delete('flute.redirects.all');

        return $rule->id;
    }
}

namespace Flute\Core\Router\Concerns;

// Guarded: a run that loads every suite into one process already has a unit test's stub by this name,
// and these tests run in their own processes, where this one is the only one.
if (!function_exists(__NAMESPACE__ . '\is_debug')) {
    /** The router compiles its table only outside debug, and a test run is always debug. */
    function is_debug(): bool
    {
        return empty($GLOBALS['zz_section_address_production']) && \is_debug();
    }
}
