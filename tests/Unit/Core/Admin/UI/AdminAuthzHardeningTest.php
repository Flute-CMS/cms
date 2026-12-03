<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Clickfwd\Yoyo\Yoyo;
use Flute\Admin\Packages\MainSettings\Pages\SettingsPage;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Routing\ActionController;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Support\FluteComponent;
use Flute\Core\Template\Controllers\YoyoController;
use Flute\Tests\Support\FluteTestCase;

final class AdminAuthzHardeningTest extends FluteTestCase
{
    public function test_a_context_without_a_checker_denies_and_only_the_permissive_one_allows(): void
    {
        self::assertFalse(( new PageContext(['a' => 1]) )->can('admin.boss'));
        self::assertFalse(( new PageContext() )->withInput(['b' => 2])->can(['admin']));
        self::assertTrue(PageContext::permissive(['a' => 1])->can('admin.boss'));
        self::assertTrue(PageContext::permissive()->withInput(['b' => 2])->can(['admin']));
    }

    public function test_action_is_refused_when_page_permission_is_missing(): void
    {
        $ran = false;
        $page = new class($ran) extends Page {
            public function __construct(
                private bool &$ran,
            ) {
            }

            public function permission(): string|array|null
            {
                return 'admin.system';
            }

            public function schema(PageContext $ctx): Schema
            {
                return Schema::make([]);
            }

            public function actions(PageContext $ctx): ActionRegistry
            {
                // No descriptor permission: the page gate is the only one.
                return ( new ActionRegistry() )->register(ActionDescriptor::make(
                    'wipe',
                )->handler(function (): ActionResult {
                    $this->ran = true;

                    return ActionResult::make();
                }));
            }
        };

        $ctx = new PageContext(['_action' => 'wipe'], [], static fn(array $perms): bool => $perms !== ['admin.system']);

        try {
            ( new ActionController() )->dispatch($page, $ctx);
        } catch (\Throwable $e) {
            // The 403 response needs the HTTP kernel; only the ordering matters here.
            self::assertNotInstanceOf(\AssertionError::class, $e);
        }

        self::assertFalse($ran, 'the handler ran before the page permission check');
    }

    public function test_sensitive_settings_sections_need_superuser(): void
    {
        $admin = new PageContext([], [], static fn(array $perms): bool => $perms !== ['admin.boss']);
        $boss = new PageContext([], [], static fn(array $perms): bool => true);

        $registry = new SettingsRegistry();
        $registry->addSection(SettingsSection::make('tickets')->permission('admin.tickets'));

        self::assertFalse(SettingsPage::canEditSection($admin, 'mailing', $registry));
        self::assertFalse(SettingsPage::canEditSection($admin, 'platform', $registry));
        self::assertFalse(SettingsPage::canEditSection($admin, 'billing', $registry));
        self::assertFalse(SettingsPage::canEditSection($admin, 'retention', $registry));
        self::assertTrue(SettingsPage::canEditSection($admin, 'cosmetics', $registry));
        self::assertTrue(SettingsPage::canEditSection($boss, 'mailing', $registry));

        $holder = new PageContext([], [], static fn(array $perms): bool => $perms === ['admin.tickets']);
        self::assertTrue(
            SettingsPage::canEditSection($holder, 'tickets', $registry),
            'the section permission opens its section',
        );
        self::assertFalse(SettingsPage::canEditSection($holder, 'cosmetics', $registry), 'and no section of the core');
        self::assertFalse(SettingsPage::canEditSection($holder, 'unknown', $registry));

        $system = new PageContext([], [], static fn(array $perms): bool => $perms === ['admin.system']);
        self::assertFalse(
            SettingsPage::canEditSection($system, 'tickets', $registry),
            'admin.system alone does not open it',
        );
    }

    public function test_live_endpoint_only_reaches_registered_component_classes(): void
    {
        Yoyo::registerComponent('authz-test-component', FluteComponent::class);
        Yoyo::registerComponent('authz-test-anonymous');

        self::assertTrue(YoyoController::isRegisteredComponent('authz-test-component'));
        self::assertFalse(YoyoController::isRegisteredComponent('authz-test-anonymous'));
        self::assertFalse(YoyoController::isRegisteredComponent('ui::components.tab-heading'));
    }
}
