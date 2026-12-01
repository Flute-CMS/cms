<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Core\Modules\Installer\Services\ModuleCatalogue;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\Group;

final class ModuleCatalogueTest extends FluteTestCase
{
    public function testOnlyFreeModulesOfTheGameAreOfferedMostInstalledFirst(): void
    {
        $rows = ModuleCatalogue::free([
            self::item('alpha', installs: 1),
            self::item('beta', installs: 9),
            self::item('paid', price: 100),
            self::item('licensed', product: ['license_required' => true]),
            self::item('encoded', product: ['ioncube_enabled' => true]),
            self::item('other-game', games: ['rust']),
            self::item('no-game', games: []),
        ], 'cs2');

        self::assertSame(['beta', 'alpha', 'no-game'], array_column($rows, 'slug'));
        self::assertSame([false, false, false], array_column($rows, 'recommended'));
    }

    public function testTheStarterKeyIsTranslatedToThePlatformsGameCode(): void
    {
        $items = [self::item('alpha', games: ['garrys-mod'])];

        self::assertCount(1, ModuleCatalogue::free($items, 'gmod'));
        self::assertCount(0, ModuleCatalogue::free($items, 'cs2'));
    }

    public function testAnUnreadableAnswerOffersNothing(): void
    {
        foreach ([null, 'x', [null], [['product' => 'x']], [self::item('bad slug/..')]] as $items) {
            self::assertSame([], ModuleCatalogue::free($items, 'cs2'));
        }
    }

    #[Group('requires-modules')]
    public function test_core_names_no_module(): void
    {
        $modules = glob(self::projectPath('app/Modules/*'), GLOB_ONLYDIR) ?: [];
        if ($modules === []) {
            self::markTestSkipped('no installed module to look for');
        }

        foreach ([
            'Services/InstallExtras.php',
            'Resources/views/steps/extras.blade.php',
            'Resources/assets/js/installer-extras.js',
        ] as $file) {
            $source = (string) file_get_contents(self::projectPath('app/Core/Modules/Installer/' . $file));

            foreach ($modules as $module) {
                self::assertStringNotContainsString(basename($module), $source, $file);
            }
        }
    }

    private static function item(
        string $slug,
        int $price = 0,
        int $installs = 0,
        array $games = ['cs2'],
        array $product = [],
    ): array {
        return [
            'product' => ['slug' => $slug, 'name' => $slug, 'description' => ''] + $product,
            'price_cents' => $price,
            'installs_count' => $installs,
            'games' => $games,
        ];
    }
}
