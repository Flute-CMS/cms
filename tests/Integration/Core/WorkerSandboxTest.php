<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Search\Services\SlashCommandsRegistry;
use Flute\Admin\UI\Home\HomeAssembler;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Router\Router;
use Flute\Core\Runtime\RequestScope;
use Flute\Core\Template\Template;
use Flute\Core\Template\TemplateCompiler;
use Flute\Core\Theme\Authoring\ThemeCheck;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** What a request builds and registers is not there for the next request a resident worker serves. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WorkerSandboxTest extends IntegrationTestCase
{
    public function test_services_routes_and_listeners_of_a_request_are_gone_for_the_next_one(): void
    {
        $container = $this->bootApp('/')->getContainer();
        $scope = new RequestScope();
        $router = $container->get(Router::class);
        $bootRoutes = count($router->getRoutes()->all());

        // Before the first request: what exists now is what the boot left.
        self::forget($scope, $container);

        $built = $container->get(\ArrayObject::class);
        app()->bind(SettingsRegistry::class, static fn(): SettingsRegistry => new SettingsRegistry());
        $settings = $container->get(SettingsRegistry::class);
        $router->get('/zz-worker-sandbox', static fn(): string => 'one user only');
        events()->addListener('zz.worker.sandbox', static fn() => null);

        self::assertSame($built, $container->get(\ArrayObject::class), 'one instance within a request');
        self::assertTrue($router->hasRoute('/zz-worker-sandbox', 'GET'));

        self::forget($scope, $container);

        self::assertNotSame($built, $container->get(\ArrayObject::class));
        self::assertNotSame(
            $settings,
            $container->get(SettingsRegistry::class),
            'settings sections cut to one admin\'s rights were kept for the next one',
        );
        self::assertFalse($router->hasRoute('/zz-worker-sandbox', 'GET'));
        self::assertNull($router->getRoutes()->get('route_' . md5('/zz-worker-sandboxGET')));
        self::assertFalse(events()->hasListeners('zz.worker.sandbox'));

        self::assertSame($router, $container->get(Router::class), 'what the boot built stays');
        self::assertCount($bootRoutes, $router->getRoutes()->all());
    }

    public function test_registries_go_back_to_what_the_boot_left(): void
    {
        $this->bootApp('/');
        $scope = new RequestScope();
        $reset = new \ReflectionMethod(RequestScope::class, 'resetStatics');
        $reset->invoke($scope);

        SlashCommandsRegistry::register('zz-worker', 'registered for one admin');
        ( new \ReflectionProperty(HomeAssembler::class, 'cache') )->setValue(null, ['one admin\'s home']);

        $reset->invoke($scope);

        self::assertNull(SlashCommandsRegistry::get('zz-worker'));
        self::assertNull(( new \ReflectionProperty(HomeAssembler::class, 'cache') )->getValue());
    }

    public function test_a_view_path_registered_again_is_searched_once(): void
    {
        $this->bootApp('/');
        $template = app(Template::class);
        $hints = static fn(): array => $template->getBlade()->__call('getFinder', [])->getHints()['zz-worker'] ?? [];

        $template->addNamespace('zz-worker', __DIR__);
        $template->addNamespace('zz-worker', __DIR__);
        $template->addNamespace('zz-worker', [__DIR__, dirname(__DIR__)]);

        self::assertSame([__DIR__, dirname(__DIR__)], $hints());
    }

    public function test_a_capability_run_left_attached_is_detached_for_the_next_request(): void
    {
        $container = $this->bootApp('/')->getContainer();
        $scope = new RequestScope();
        $capabilities = $container->get(\Flute\Core\Ai\Capabilities\CapabilityRegistry::class);
        self::forget($scope, $container);

        $capabilities->journal(new class implements \Flute\Core\Ai\Capabilities\ChangeJournalInterface {
            public function record(
                string $run,
                string $capability,
                string $method,
                \Flute\Core\Ai\Capabilities\Change $change,
            ): void {
            }

            public function changes(string $run): array
            {
                return [];
            }
        }, 'run-1');
        self::assertSame('run-1', $capabilities->run());
        self::forget($scope, $container);

        self::assertSame('', $capabilities->run());
        self::assertFalse($capabilities->journaling());
    }

    public function test_a_view_compiled_under_the_admins_components_is_not_served_to_the_site(): void
    {
        $this->bootApp('/');
        $blade = app(Template::class)->getBlade();
        $compiler = $blade->compiler();
        self::assertInstanceOf(TemplateCompiler::class, $compiler);
        self::assertSame($compiler, $blade->__call('getContainer', [])->make('blade.compiler'));
        self::assertSame($compiler, $blade->__call('getEngineResolver', [])->resolve('blade')->getCompiler());

        $view = sys_get_temp_dir() . '/zz-worker-button-' . getmypid() . '.blade.php';
        file_put_contents($view, '<x-button>Go</x-button>');
        $site = $compiler->getCompiledPath($view);
        $kit = $compiler->getClassComponentAliases()['button'];
        $blade->file($view)->render();

        try {
            // What an admin request does to the table: its own button, and components the site does not have.
            $compiler->component('Core.Modules.Admin.Resources.views.components.button', 'button');
            $compiler->component('Core.Modules.Admin.Resources.views.components.help-tip', 'help-tip');
            $admin = $compiler->getCompiledPath($view);
            $blade->file($view)->render();

            self::assertNotSame($site, $admin, 'one compiled file for two component tables');
            self::assertStringContainsString('Core.Modules.Admin', (string) file_get_contents($admin));
            self::assertStringNotContainsString('Core.Modules.Admin', (string) file_get_contents($site));

            ( new RequestScope() )->reset(app()->getContainer());

            self::assertSame($kit, $compiler->getClassComponentAliases()['button']);
            self::assertArrayNotHasKey('help-tip', $compiler->getClassComponentAliases());
            self::assertSame($site, $compiler->getCompiledPath($view));
            $blade->file($view)->render();
            self::assertStringContainsString($kit, (string) file_get_contents($site));
        } finally {
            @unlink($view);
        }
    }

    public function test_the_admin_panel_leaves_the_public_table_to_the_site(): void
    {
        $app = $this->bootApp('/admin');
        $app->get(\Flute\Core\Database\DatabaseConnection::class)->getOrm();
        $compiler = app(Template::class)->getBlade()->compiler();
        self::assertInstanceOf(TemplateCompiler::class, $compiler);
        $kit = $compiler->getClassComponentAliases()['button'];
        // Request hooks of a core provider before the admin's and of a module after it.
        $compiler->component('ui::components.card', 'early-card');

        $permission = \Flute\Core\Database\Entities\Permission::query()->where(['name' => 'admin.boss'])->fetchOne();
        self::assertNotNull($permission);
        $role = new \Flute\Core\Database\Entities\Role();
        $role->name = 'phpunit_sandbox_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();
        $user = new \Flute\Core\Database\Entities\User();
        $user->name = 'PHPUnit Sandbox Admin';
        $user->email = 'phpunit_sandbox_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();

        try {
            user()->setCurrentUser($user);
            $app->get(\Flute\Admin\AdminPanel::class)->initialize();
            $compiler->component('ui::components.card', 'late-card');
            $compiler->anonymousComponentPath(sys_get_temp_dir(), 'late');

            $public = $compiler->publicTable();
            self::assertArrayHasKey('help-tip', $compiler->getClassComponentAliases());
            self::assertNotSame($kit, $compiler->getClassComponentAliases()['button']);
            self::assertArrayNotHasKey('help-tip', $public[0]);
            self::assertSame($kit, $public[0]['button']);
            self::assertArrayHasKey('early-card', $public[0]);
            self::assertArrayHasKey('late-card', $public[0]);
            self::assertSame('late', end($public[2])['prefix'] ?? null);
        } finally {
            user()->clearCurrentUser();
            $user->delete();
            $role->delete();
        }
    }

    public function test_a_draft_view_removed_before_its_include_is_compiled_again(): void
    {
        $this->bootApp('/');
        $engine = app(Template::class)->getBlade()->__call('getEngineResolver', [])->resolve('blade');
        $dir = sys_get_temp_dir() . '/zz-worker-' . getmypid() . '/' . TemplateCompiler::PREVIEWS;
        @mkdir($dir, 0o775, true);
        $view = dirname($dir) . '/page.blade.php';
        file_put_contents($view, 'Hello {{ 1 + 1 }}');
        // Maintenance removes the compiled file after the engine found it fresh and before it is included.
        $compiler = new class(new \Illuminate\Filesystem\Filesystem(), $dir) extends
            \Illuminate\View\Compilers\BladeCompiler {
            public function isExpired($path)
            {
                $this->compile($path);
                @unlink($this->getCompiledPath($path));

                return false;
            }
        };

        try {
            self::assertSame('Hello 2', ( new ( $engine::class )($compiler) )->get($view));
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
            @unlink($view);
            @rmdir(dirname($dir));
        }
    }

    public function test_a_theme_check_leaves_the_engines_components_alone(): void
    {
        $this->bootApp('/');
        $compiler = app(Template::class)->getBlade()->compiler();
        $theme = 'zz-worker-' . getmypid();
        $root = BASE_PATH . "app/Themes/{$theme}";
        @mkdir($root . '/views/components', 0o775, true);
        file_put_contents($root . '/theme.json', '{"name":"zz","extends":"standard"}');
        file_put_contents(
            $root . '/views/components/button.blade.php',
            '<button {{ $attributes }}>{{ $slot }}</button>',
        );
        // Only the admin has it: a public page of this theme would not compile.
        file_put_contents($root . '/views/page.blade.php', '<x-help-tip text="x" />');
        file_put_contents($root . '/views/card.blade.php', '<x-example-card>x</x-example-card>');
        // A module's request hook registers it after the boot: public pages have it.
        $compiler->component('ui::components.card', 'example-card');
        self::assertInstanceOf(TemplateCompiler::class, $compiler);
        // What the admin panel does before it puts its components in.
        $compiler->rememberPublicTable();
        $compiler->component('Core.Modules.Admin.Resources.views.components.help-tip', 'help-tip');
        $before = $compiler->getClassComponentAliases();

        try {
            $report = ( new ThemeCheck() )->run($theme, render: false);
            $after = $compiler->getClassComponentAliases();
        } finally {
            ( new RequestScope() )->reset(app()->getContainer());
            foreach ([
                'views/page.blade.php',
                'views/card.blade.php',
                'views/components/button.blade.php',
                'theme.json',
            ] as $file) {
                @unlink("{$root}/{$file}");
            }
            @rmdir("{$root}/views/components");
            @rmdir("{$root}/views");
            @rmdir($root);
        }

        self::assertSame($before, $after);
        self::assertStringContainsString('help-tip', implode("\n", $report['lines']));
        self::assertStringNotContainsString('example-card', implode("\n", $report['lines']));
    }

    private static function forget(RequestScope $scope, \DI\Container $container): void
    {
        ( new \ReflectionMethod(RequestScope::class, 'forgetWhatTheRequestBuilt') )->invoke($scope, $container);
    }
}
