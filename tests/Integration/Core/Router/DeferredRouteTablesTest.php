<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Router;

use Closure;
use Flute\Core\Router\CompiledRouteDumper;
use Flute\Core\Router\Router;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Integration\Core\Fixtures\SectionAddressForumController;
use Flute\Tests\Integration\Core\Fixtures\SectionAddressShopController;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\Routing\Generator\Dumper\CompiledUrlGeneratorDumper;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route as SymfonyRoute;
use Symfony\Component\Routing\RouteCollection;
use Throwable;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DeferredRouteTablesTest extends IntegrationTestCase
{
    private const TABLES = [
        'routes',
        'frontCompilableRoutes',
        'adminCompilableRoutes',
        'frontDynamicRoutes',
        'adminDynamicRoutes',
    ];

    private string $directory = '';

    protected function tearDown(): void
    {
        Router::$deferTables = null;
        CompiledRouteDumper::$directory = null;
        if ($this->directory !== '') {
            array_map('unlink', glob($this->directory . '/*') ?: []);
            rmdir($this->directory);
        }

        parent::tearDown();
    }

    /**
     * The payload crosses a process boundary through PHPUnit's text-template rendering, which replaces literal `{name}`
     * inside route paths; base64 keeps the serialized tables inert to that substitution.
     *
     * @return string base64 of array{tables: array<string, list<mixed>>, urls: array<string, string>, generator: string, paths: array<string, bool>}
     */
    public function test_eager_registration_of_the_whole_tree(): string
    {
        Router::$deferTables = false;
        $router = $this->boot();
        $routes = $router->getRoutes();
        self::assertGreaterThan(100, count($routes));

        return base64_encode(serialize([
            'tables' => $this->tables($router),
            'urls' => self::urls($routes, static fn(string $name, array $parameters): string => $router->url(
                $name,
                $parameters,
            )),
            'generator' => ( new CompiledUrlGeneratorDumper($routes) )->dump(),
            'paths' => self::paths($routes, $router),
        ]));
    }

    /**
     * @param string $eager64 base64 of array{tables: array<string, list<mixed>>, urls: array<string, string>, generator: string, paths: array<string, bool>}
     */
    #[Depends('test_eager_registration_of_the_whole_tree')]
    public function test_the_record_answers_and_rebuilds_as_eager_registration_did(string $eager64): string
    {
        /** @var array{tables: array<string, list<mixed>>, urls: array<string, string>, generator: string, paths: array<string, bool>} $eager */
        $eager = unserialize((string) base64_decode($eager64, true), ['allowed_classes' => false]);
        Router::$deferTables = true;
        $router = $this->boot();
        self::assertNotNull($this->record($router), 'something read the tables while the app booted');

        $fingerprint = $this->fingerprint($router);
        self::assertNotNull($fingerprint);
        $this->directory = sys_get_temp_dir() . '/zz-deferred-routes-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        CompiledRouteDumper::$directory = $this->directory;
        file_put_contents(CompiledRouteDumper::named('urls', $fingerprint), $eager['generator']);

        $lookup = new ReflectionMethod(Router::class, 'deferredRoute');
        foreach ($eager['tables']['routes'] as [$name, $data]) {
            self::assertTrue($router->hasNamedRoute($name), $name);
            $route = $lookup->invoke($router, $name);
            self::assertInstanceOf(SymfonyRoute::class, $route, $name);
            self::assertSame($data, self::data($route), $name);
        }
        self::assertFalse($router->hasNamedRoute('zz.nowhere'));

        foreach ($eager['paths'] as $path => $exists) {
            self::assertSame($exists, $router->hasRoute($path, 'GET'), $path);
        }
        self::assertSame($eager['urls'], self::urls($this->eagerRoutes($eager), static fn(
            string $name,
            array $parameters,
        ): string => $router->url($name, $parameters)));
        self::assertNotNull($this->record($router), 'answering by name built the tables');
        self::assertSame($fingerprint, $this->fingerprint($router));

        $router->materializeRoutes();
        self::assertSame($eager['tables'], $this->tables($router));

        return $fingerprint;
    }

    #[Depends('test_the_record_answers_and_rebuilds_as_eager_registration_did')]
    public function test_the_same_tree_gets_the_same_name_in_another_process(string $fingerprint): void
    {
        Router::$deferTables = true;

        self::assertSame($fingerprint, $this->fingerprint($this->boot()));
    }

    public function test_another_controller_or_a_route_behind_a_flag_is_another_table(): void
    {
        $this->bootApp();
        Router::$deferTables = true;
        $this->directory = sys_get_temp_dir() . '/zz-deferred-routes-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        CompiledRouteDumper::$directory = $this->directory;

        $build = static function (bool $module, bool $flag): Router {
            $router = new Router(app()->getContainer());
            $router->registerAttributeRoutesFromClass(SectionAddressShopController::class);
            if ($module) {
                $router->registerAttributeRoutesFromClass(SectionAddressForumController::class);
            }
            if ($flag) {
                $router->group(['middleware' => 'guest'], static function (Router $router): void {
                    $router->get('/zz-flagged', [SectionAddressShopController::class, 'index'])->name('zz.flagged');
                });
            }

            return $router;
        };

        $names = [];
        foreach ([[false, false], [true, false], [false, true]] as [$module, $flag]) {
            $router = $build($module, $flag);
            $names[] = $fingerprint = (string) $this->fingerprint($router);
            $router->materializeRoutes();
            $dumper = new CompiledRouteDumper();
            $dumper->dumpUrls($router->getRoutes(), CompiledRouteDumper::named('urls', $fingerprint));
            $dumper->dump(
                ( new ReflectionProperty(Router::class, 'frontCompilableRoutes') )->getValue($router),
                CompiledRouteDumper::named('front', $fingerprint),
            );
        }
        self::assertCount(3, array_unique($names));

        $plain = $build(false, false);
        self::assertSame('/zz-shop/cart/5', $plain->url('zzshop.cart', ['id' => 5]));
        self::assertFalse($plain->hasNamedRoute('zz.flagged'));
        self::assertFalse($plain->hasNamedRoute('zzforum.index'));
        $matcher = CompiledRouteDumper::matcher(
            CompiledRouteDumper::named('front', (string) $this->fingerprint($plain)),
            new RequestContext(),
        );
        self::assertSame('zzshop.cart', $matcher?->match('/zz-shop/cart/5')['_route']);
        self::assertFalse($plain->hasRoute('/zz-late', 'GET'));
        $plain->get('/zz-late', [SectionAddressShopController::class, 'index']);
        self::assertTrue($plain->hasRoute('/zz-late', 'GET'));
        self::assertTrue($plain->hasRoute('/zz-late', 'HEAD'));
        self::assertNotNull($this->record($plain));

        $flagged = $build(false, true);
        self::assertSame('/zz-flagged', $flagged->url('zz.flagged'));
        self::assertTrue($flagged->hasRoute('/zz-flagged', 'GET'));
        self::assertNotNull($this->record($flagged));

        $this->expectExceptionMessage("Route 'zz.flagged' not found.");
        $plain->url('zz.flagged');
    }

    public function test_a_section_moved_to_another_address_is_another_table(): void
    {
        $this->bootApp();
        Router::$deferTables = true;
        $this->directory = sys_get_temp_dir() . '/zz-deferred-routes-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        CompiledRouteDumper::$directory = $this->directory;
        app(ConfigurationService::class)->set('zzshop.memory', new \stdClass());

        $build = static function (): Router {
            $router = new Router(app()->getContainer());
            $router->registerAttributeRoutesFromClass(SectionAddressShopController::class);

            return $router;
        };

        $first = $build();
        $before = (string) $this->fingerprint($first);
        ( new CompiledRouteDumper() )->dumpUrls($first->getRoutes(), CompiledRouteDumper::named('urls', $before));

        app(ConfigurationService::class)->set('zzshop.slug', 'zz-store');
        $moved = $build();
        self::assertNotSame($before, $this->fingerprint($moved));
        self::assertSame('/zz-store/cart/5', $moved->url('zzshop.cart', ['id' => 5]));

        $first->followSectionAddresses();
        self::assertNull($this->record($first));
        self::assertSame('/zz-store/cart/5', $first->url('zzshop.cart', ['id' => 5]));
    }

    private function boot(): Router
    {
        $this->bootApp();
        $router = app()->getContainer()->get(Router::class);
        $router->registerAttributeRoutesFromClass(SectionAddressShopController::class);
        $router->registerAttributeRoutesFromClass(SectionAddressForumController::class);

        return $router;
    }

    private function record(Router $router): ?array
    {
        return ( new ReflectionProperty(Router::class, 'deferred') )->getValue($router);
    }

    private function fingerprint(Router $router): ?string
    {
        return ( new ReflectionMethod(Router::class, 'routesFingerprint') )->invoke($router);
    }

    /** @return array<string, list<mixed>> */
    private function tables(Router $router): array
    {
        $tables = [];
        foreach (self::TABLES as $table) {
            /** @var RouteCollection $collection */
            $collection = ( new ReflectionProperty(Router::class, $table) )->getValue($router);
            foreach ($collection as $name => $route) {
                $tables[$table][] = [$name, self::data($route)];
            }
        }

        return $tables;
    }

    /** @return list<mixed> */
    private static function data(SymfonyRoute $route): array
    {
        $defaults = array_map(static fn(mixed $value): mixed => (
            $value instanceof Closure ? 'closure' : ( is_object($value) ? $value::class : $value )
        ), $route->getDefaults());

        return [
            $route->getPath(),
            $route->getHost(),
            $route->getMethods(),
            $route->getSchemes(),
            $defaults,
            $route->getRequirements(),
            $route->getOptions(),
            $route->getCondition(),
        ];
    }

    /**
     * @param array{tables: array<string, list<mixed>>} $eager
     */
    private function eagerRoutes(array $eager): RouteCollection
    {
        $routes = new RouteCollection();
        foreach ($eager['tables']['routes'] as [$name, $data]) {
            $routes->add($name, new SymfonyRoute($data[0], $data[4], $data[5], $data[6], $data[1], $data[3], $data[2]));
        }

        return $routes;
    }

    /**
     * @param Closure(string, array<string, string>): string $link
     * @return array<string, string>
     */
    private static function urls(RouteCollection $routes, Closure $link): array
    {
        $urls = [];
        foreach ($routes as $name => $route) {
            $parameters = array_fill_keys($route->compile()->getPathVariables(), '7');
            try {
                $urls[$name] = $link($name, $parameters + ['zz' => 'q']);
            } catch (Throwable $e) {
                $urls[$name] = $e::class . ': ' . $e->getMessage();
            }
        }

        return $urls;
    }

    /** @return array<string, bool> */
    private static function paths(RouteCollection $routes, Router $router): array
    {
        $paths = ['/zz-nowhere' => false, '/zz-shop' => true];
        foreach ($routes as $route) {
            $paths[$route->getPath()] = $router->hasRoute($route->getPath(), 'GET');
        }

        return $paths;
    }
}
