<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\Runtime;
use Flute\Tests\Support\FluteTestCase;

/**
 * A stub page that declares a permission, to exercise authorize().
 */
final class SpineFakePage extends Page
{
    /** @var null|string|string[] */
    public string|array|null $perm = null;

    public function schema(PageContext $ctx): Schema
    {
        return Schema::make([
            Component::make('section', 'sec')->prop('title', 'Hello'),
        ]);
    }

    public function permission(): string|array|null
    {
        return $this->perm;
    }
}

/**
 * A page that leaves everything at the base defaults.
 */
final class SpineDefaultPage extends Page
{
    public function schema(PageContext $ctx): Schema
    {
        return Schema::make();
    }
}

final class RuntimeSpineTest extends FluteTestCase
{
    protected function setUp(): void
    {
        unset($GLOBALS['__spine_runtime_mode']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__spine_runtime_mode']);
    }

    public function test_runtime_defaults_to_new(): void
    {
        // Unset config value (or absent helper) => the new runtime is the default.
        unset($GLOBALS['__spine_runtime_mode']);
        $this->withConfigStub(static function (): void {
            self::assertSame('new', Runtime::mode());
            self::assertTrue(Runtime::isNew());
            self::assertFalse(Runtime::isDual());
            self::assertFalse(Runtime::isLegacy());
        });
    }

    public function test_runtime_mode_normalizes_known_values(): void
    {
        // Provide a temporary config() stub returning each mode in turn.
        foreach (['legacy', 'dual', 'new'] as $mode) {
            $GLOBALS['__spine_runtime_mode'] = $mode;
            $this->withConfigStub(static function () use ($mode): void {
                self::assertSame($mode, Runtime::mode());
            });
        }
    }

    public function test_runtime_mode_falls_back_for_unknown_value(): void
    {
        $GLOBALS['__spine_runtime_mode'] = 'garbage';
        $this->withConfigStub(static function (): void {
            self::assertSame('new', Runtime::mode());
        });
    }

    public function test_default_page_authorizes_when_no_permission(): void
    {
        $page = new SpineDefaultPage();
        $ctx = PageContext::permissive();

        self::assertNull($page->title());
        self::assertNull($page->permission());
        self::assertTrue($page->authorize($ctx));
        self::assertInstanceOf(ActionRegistry::class, $page->actions($ctx));
        self::assertTrue($page->actions($ctx)->isEmpty());
    }

    public function test_page_authorize_delegates_to_context_when_permission_set(): void
    {
        $page = new SpineFakePage();
        $page->perm = 'admin.users';

        $granting = new PageContext([], [], static fn(array $p): bool => true);
        $denying = new PageContext([], [], static fn(array $p): bool => false);

        self::assertTrue($page->authorize($granting));
        self::assertFalse($page->authorize($denying));
    }

    public function test_page_authorize_true_when_permission_empty(): void
    {
        $page = new SpineFakePage();
        $page->perm = '';

        $denying = new PageContext([], [], static fn(array $p): bool => false);

        // Empty permission means "no extra permission" — authorizer not consulted.
        self::assertTrue($page->authorize($denying));
    }

    public function test_view_name_maps_type_to_admin_schema_partial(): void
    {
        $renderer = new ComponentRenderer();

        self::assertSame('admin::ui.schema.section', $renderer->viewName(Component::make('section')));
        self::assertSame('admin::ui.schema.page-header', $renderer->viewName(Component::make('page-header')));
    }

    public function test_unknown_component_degrades_to_comment_in_dual_mode(): void
    {
        // Without template() bootstrapped, every view is "missing", so the
        // renderer takes the unknown-component path. Dual mode degrades rather
        // than throwing (the default `new` mode throws strictly).
        $GLOBALS['__spine_runtime_mode'] = 'dual';
        $this->withConfigStub(static function (): void {
            $renderer = new ComponentRenderer();

            $html = $renderer->render(Schema::make([
                Component::make('button'),
                Component::make('mystery-type'),
            ]));

            self::assertStringContainsString('<!-- unknown component: button -->', $html);
            self::assertStringContainsString('<!-- unknown component: mystery-type -->', $html);
        });
    }

    public function test_unknown_component_comment_is_sanitized(): void
    {
        $GLOBALS['__spine_runtime_mode'] = 'dual';
        $this->withConfigStub(static function (): void {
            $renderer = new ComponentRenderer();

            $html = $renderer->renderComponent(Component::make('evil--><script>x'));

            self::assertStringNotContainsString('<script>', $html);
            self::assertStringContainsString('<!-- unknown component:', $html);
        });
    }

    /**
     * Define a temporary global config() stub for the duration of the callback.
     * It reads $GLOBALS['__spine_runtime_mode'] for the admin.ui_runtime key.
     */
    private function withConfigStub(callable $fn): void
    {
        if (!function_exists('config')) {
            // @mago-expect lint:no-eval — declares a global config() stub from a namespaced test.
            eval('function config($key = null, $default = null) {'
                . ' if ($key === "admin.ui_runtime") {'
                . ' return $GLOBALS["__spine_runtime_mode"] ?? $default; }'
                . ' return $default; }');
        }

        $fn();
    }
}
