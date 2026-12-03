<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\MainSettings;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsProviderInterface;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A link to a settings section by id lands where its owner put it. Own process: it needs global app() and url(). */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SettingsPlacementUrlTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once \BASE_PATH . 'tests/Support/isolated_app.php';

        $registry = new SettingsRegistry();
        $registry->addSection(SettingsSection::make('example')->owner('Example'));
        $GLOBALS['__isolated_services'] = [SettingsRegistry::class => $registry];
    }

    public function test_a_module_section_links_to_its_module_page(): void
    {
        self::assertSame('/admin/modules/Example/settings#example', SettingsPlacement::urlOf('example'));
    }

    public function test_an_unknown_section_links_into_the_site_settings(): void
    {
        self::assertSame('/admin/main-settings#example-missing', SettingsPlacement::urlOf('example-missing'));
    }

    public function test_a_module_without_settings_of_its_own_has_no_page(): void
    {
        $surfaces = new SurfaceRegistry();
        $surfaces->add(
            SurfaceKeys::ADMIN_SETTINGS,
            new class implements SettingsProviderInterface {
                public function register(SettingsRegistry $registry): void
                {
                    $registry->addSection(SettingsSection::make('kit'));
                    $registry->add(SettingDefinition::make('kit.on')->section('kit'));
                }
            },
            null,
            'kit.manage',
        );
        $GLOBALS['__isolated_services'][SurfaceRegistry::class] = $surfaces;

        self::assertTrue(SettingsPlacement::hasPage('Kit', static fn(): string => 'Kit'));
        self::assertFalse(SettingsPlacement::hasPage('Other', static fn(): string => 'Kit'));
    }
}
