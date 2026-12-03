<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\MainSettings\MainSettingsPackage;
use Flute\Admin\Packages\MainSettings\Pages\ModuleSettingsPage;
use Flute\Admin\Packages\MainSettings\Pages\SettingsPage;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\UI\Action\ActionExecutor;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsAction;
use Flute\Admin\UI\Settings\SettingsProviderInterface;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Integration\Core\Fixtures\SettingsActionProbe;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A module section with its own permission: its holder sees and saves that section only; a core section stays behind admin.system.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SettingsSectionPermissionTest extends IntegrationTestCase
{
    private const OWN = 'admin.phpunitdesk.settings';

    public function test_the_holder_of_a_section_permission_gets_the_page_with_that_section_only(): void
    {
        $this->bootApp();
        $holder = $this->context([self::OWN]);
        $this->bindRegistryFor($holder);
        $page = new SettingsPage();

        self::assertTrue($page->authorize($holder));
        self::assertFalse($page->authorize($this->context(['admin.users'])), 'another narrow permission opens nothing');
        self::assertTrue($page->authorize($this->context(['admin.system'])));

        self::assertTrue(SettingsPage::canEditSection($holder, 'phpunitdesk'));
        self::assertFalse(SettingsPage::canEditSection($holder, 'billing'), 'the page draws only what this allows');
    }

    public function test_saving_a_section_of_the_core_with_a_section_permission_is_refused(): void
    {
        $this->bootApp();
        $holder = $this->context([self::OWN]);
        $this->bindRegistryFor($holder);
        $page = new SettingsPage();
        $before = config('lk.transfer_enabled');

        try {
            ( new ActionExecutor() )->execute(
                $page->actions($foreign = $holder->withInput(['_section' => 'billing', 'transfer_enabled' => '1'])),
                'saveSection',
                $foreign,
            );
            self::fail('A foreign section must not be saved.');
        } catch (ActionUnauthorizedException) {
            self::assertSame($before, config('lk.transfer_enabled'));
        }

        $own = $holder->withInput(['_section' => 'phpunitdesk']);
        self::assertTrue($page->actions($own)->get('saveSection')?->isAuthorized($own));

        $system = $this->context(['admin.system'])->withInput(['_section' => 'phpunitdesk']);
        self::assertFalse(
            $page->actions($system)->get('saveSection')?->isAuthorized($system),
            'the section is not there for a user without its permission',
        );
    }

    public function test_a_section_action_runs_for_its_holder_only_and_asks_to_confirm_the_login(): void
    {
        $this->bootApp();
        $holder = $this->context([self::OWN]);
        $this->bindRegistryFor($holder);
        $page = new SettingsPage();

        $rotate = $holder->withInput(['_section' => 'phpunitdesk', '_setting_action' => 'rotate']);
        $descriptor = $page->actions($rotate)->get('sectionAction');
        self::assertNotNull($descriptor);
        self::assertTrue($descriptor->needsElevation($rotate));
        $result = ( new ActionExecutor() )->execute($page->actions($rotate), 'sectionAction', $rotate);
        self::assertSame('rotated', $result->operations()[0]['payload']['message']);

        $ping = $holder->withInput(['_section' => 'phpunitdesk', '_setting_action' => 'ping']);
        self::assertFalse($page->actions($ping)->get('sectionAction')?->needsElevation($ping));

        $unknown = $holder->withInput(['_section' => 'phpunitdesk', '_setting_action' => 'nope']);
        $refused = ( new ActionExecutor() )->execute($page->actions($unknown), 'sectionAction', $unknown);
        self::assertSame('error', $refused->operations()[0]['payload']['type']);

        $stranger = $this->context(['admin.users'])->withInput([
            '_section' => 'phpunitdesk',
            '_setting_action' => 'rotate',
        ]);
        $this->expectException(ActionUnauthorizedException::class);
        ( new ActionExecutor() )->execute($page->actions($stranger), 'sectionAction', $stranger);
    }

    public function test_a_section_action_is_drawn_as_a_button_of_the_section(): void
    {
        $this->bootApp();

        template()->addNamespace(
            'admin-main-settings',
            BASE_PATH . 'app/Core/Modules/Admin/Packages/MainSettings/Resources/views',
        );

        $html = view('admin-main-settings::action-row', [
            'section' => 'phpunitdesk',
            'action' => new SettingsAction('rotate', 'Keys', 'Reissue', SettingsActionProbe::class, confirm: 'Sure?'),
        ])->render();

        self::assertStringContainsString('data-flute-action="sectionAction"', $html);
        self::assertStringContainsString('data-confirm="Sure?"', $html);
        self::assertSame(
            ['_section' => 'phpunitdesk', '_setting_action' => 'rotate'],
            json_decode(
                html_entity_decode((string) preg_replace('/.*data-action-params="([^"]*)".*/s', '$1', $html)),
                true,
            ),
        );
    }

    public function test_a_module_section_moves_to_the_module_settings_page_and_old_links_follow(): void
    {
        $this->bootApp();
        $holder = $this->context([self::OWN]);
        $this->bindRegistryFor($holder, owner: 'PhpunitDesk');
        $main = new SettingsPage();
        $own = new ModuleSettingsPage();
        $at = $this->context([self::OWN], 'PhpunitDesk');

        self::assertFalse($main->authorize($holder), 'the site settings no longer hold the module section');
        self::assertTrue($own->authorize($at));
        self::assertFalse($own->authorize($this->context(['admin.users'], 'PhpunitDesk')));
        self::assertFalse($own->authorize($this->context([self::OWN], 'Other')));

        $section = app(SettingsRegistry::class)->section('phpunitdesk');
        self::assertNotNull($section);
        self::assertStringEndsWith('/admin/modules/PhpunitDesk/settings#phpunitdesk~x', SettingsPlacement::urlFor(
            $section,
            'x',
        ));
        $billing = app(SettingsRegistry::class)->section('billing');
        self::assertNotNull($billing);
        self::assertStringEndsWith('/admin/main-settings#billing', SettingsPlacement::urlFor($billing));

        template()->addNamespace(
            'admin-main-settings',
            BASE_PATH . 'app/Core/Modules/Admin/Packages/MainSettings/Resources/views',
        );
        $system = $this->context([self::OWN, 'admin.system', 'admin.boss']);
        $components = $main->schema($system)->components();
        $html = (string) json_encode($components[1]->toArray());
        self::assertStringNotContainsString('settings-section-phpunitdesk', $html);
        self::assertStringContainsString('settings-section-billing', $html);
        // The old `#phpunitdesk` address is sent on to the new page by settings.js.
        preg_match('/data-moved="([^"]*)"/', (string) $components[2]->getProp('html'), $moved);
        self::assertSame(
            (string) url('/admin/modules/PhpunitDesk/settings'),
            json_decode(html_entity_decode($moved[1] ?? ''), true)['phpunitdesk'] ?? null,
        );

        $save = $at->withInput(['_section' => 'phpunitdesk']);
        self::assertTrue($own->actions($save)->get('saveSection')?->isAuthorized($save));
    }

    /** @param list<string> $held */
    private function context(array $held, string $module = ''): PageContext
    {
        return new PageContext(
            [],
            $module !== '' ? ['key' => $module] : [],
            static fn(array $permissions): bool => array_diff($permissions, $held) === [],
        );
    }

    private function bindRegistryFor(PageContext $ctx, string $owner = ''): void
    {
        $provider = new class implements SettingsProviderInterface {
            public function register(SettingsRegistry $registry): void
            {
                $registry->addSection(
                    SettingsSection::make('phpunitdesk')
                        ->label('phpunitdesk')
                        ->action(
                            new SettingsAction('rotate', 'Keys', 'Reissue', SettingsActionProbe::class),
                            new SettingsAction('ping', 'Ping', 'Check', SettingsActionProbe::class, elevated: false),
                        ),
                );
                $registry->add(SettingDefinition::make('phpunitdesk.open')->section('phpunitdesk'));
            }
        };
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::ADMIN_SETTINGS, $provider, permission: self::OWN);

        $registry = new SettingsRegistry();
        $registry->addSection(SettingsSection::make('billing')->label('billing'));
        $registry->add(SettingDefinition::make('lk.transfer_enabled')->section('billing')->input('transfer_enabled'));
        MainSettingsPackage::moduleSections(
            $registry,
            $surfaces,
            static fn(string $p): bool => $ctx->can($p),
            static fn(): string => $owner,
        );

        app()->bind(SettingsRegistry::class, $registry);
    }
}
