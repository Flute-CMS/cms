<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\ModuleNavItem;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\ModulesManager\Actions\ModuleInstall;
use Flute\Core\ModulesManager\Actions\ModuleUninstall;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\ModulesManager\ModuleMenu;
use Flute\Core\Router\SectionAddress;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The engine creates a module's menu item once, moves it with the section's address and removes it on uninstall. */
#[Group('solo')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleMenuTest extends IntegrationTestCase
{
    private const KEY = 'Zzmenu';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();

        $this->root = path('app/Modules/' . self::KEY);
        foreach (['en' => 'Arsenal', 'ru' => 'Арсенал'] as $locale => $title) {
            mkdir("{$this->root}/Resources/lang/{$locale}", 0o775, true);
            file_put_contents(
                "{$this->root}/Resources/lang/{$locale}/zzmenu.php",
                '<?php return ' . var_export(['title' => $title], true) . ';',
            );
        }
        mkdir("{$this->root}/Resources/config", 0o775, true);
        file_put_contents("{$this->root}/Resources/config/zzmenu.php", "<?php return ['slug' => ''];");

        app(ConfigurationService::class)->set('lang.available', ['en', 'ru']);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
        // Removed within the same second, the lang folder's parent keeps its mtime: flush or the next test loads a catalogue of missing files.
        app(\Flute\Core\Modules\Translation\Services\TranslationCache::class)->flushAll(['en', 'ru']);
        array_map('unlink', glob((string) getenv('CONFIG_WRITE_DIRECTORY') . '/zz*.php') ?: []);
        foreach (NavbarItem::query()->where('url', 'like', '/zz-%')->fetchAll() as $item) {
            $item->delete();
        }
        foreach (ModuleNavItem::findAll(['module' => self::KEY]) as $record) {
            $record->delete();
        }
        self::assertSame([], glob(BASE_PATH . 'config/zz*.php') ?: [], 'the test wrote into the repository config/');

        parent::tearDown();
    }

    public function test_install_puts_the_declared_item_last_in_every_language_and_records_the_owner(): void
    {
        $last = NavbarItem::nextPosition();

        ModuleMenu::install($this->module());

        $item = NavbarItem::findOne(['url' => '/zz-arsenal/new']);
        self::assertNotNull($item);
        self::assertSame($last, $item->position);
        self::assertSame('tb.outline.sword', $item->icon);
        self::assertSame(['en' => 'Arsenal', 'ru' => 'Арсенал'], json_decode($item->title, true));
        self::assertSame([$item->id], ModuleMenu::owned(self::KEY));
    }

    public function test_a_second_install_or_an_update_adds_nothing(): void
    {
        ModuleMenu::install($this->module());
        ModuleMenu::install($this->module());
        ModuleMenu::adopt($this->module());

        self::assertCount(1, NavbarItem::findAll(['url' => '/zz-arsenal/new']));
        self::assertCount(1, ModuleMenu::owned(self::KEY));
    }

    public function test_the_item_follows_the_address_of_the_section_and_still_leaves_with_the_module(): void
    {
        ModuleMenu::install($this->module());

        app(ConfigurationService::class)->set('zzmenu.slug', 'zz-armory');
        SectionAddress::moved('zzmenu.slug', 'zz-arsenal', 'zz-armory');

        self::assertSame('/zz-armory/new', SectionAddress::path('/{@zzmenu.slug:zz-arsenal}/new'));
        $item = NavbarItem::findByPK(ModuleMenu::owned(self::KEY)[0]);
        self::assertSame('/zz-armory/new', $item->url);

        // The owner then pointed the item somewhere else entirely: it is still the module's.
        $item->url = '/zz-elsewhere';
        $item->save();
        ModuleMenu::remove($this->module());

        self::assertNull(NavbarItem::findByPK($item->id));
        self::assertSame([], ModuleMenu::owned(self::KEY));
    }

    public function test_what_the_site_owner_did_with_the_item_stays(): void
    {
        ModuleMenu::install($this->module());
        $item = NavbarItem::findOne(['url' => '/zz-arsenal/new']);
        $item->title = 'Guns';
        $item->position = 1;
        $item->save();

        ModuleMenu::adopt($this->module());
        ModuleMenu::install($this->module());

        $item = NavbarItem::findByPK($item->id);
        self::assertSame('Guns', $item->title);
        self::assertSame(1, $item->position);

        $item->delete();
        ModuleMenu::adopt($this->module());
        ModuleMenu::install($this->module());

        self::assertNull(NavbarItem::findOne(['url' => '/zz-arsenal/new']), 'a deleted item must not come back');
    }

    public function test_an_item_left_by_a_former_installer_is_adopted_on_update_and_removed_even_unrecorded(): void
    {
        $legacy = new NavbarItem();
        $legacy->title = 'Arsenal';
        $legacy->url = '/zz-arsenal/new';
        $legacy->position = NavbarItem::nextPosition();
        $legacy->saveOrFail();

        ModuleMenu::remove($this->module());
        self::assertNull(NavbarItem::findByPK($legacy->id), 'found by its address while nothing is recorded');

        $legacy = new NavbarItem();
        $legacy->title = 'Arsenal';
        $legacy->url = '/zz-arsenal/new';
        $legacy->saveOrFail();

        ModuleMenu::adopt($this->module());

        self::assertSame([$legacy->id], ModuleMenu::owned(self::KEY));
        self::assertCount(1, NavbarItem::findAll(['url' => '/zz-arsenal/new']));
    }

    public function test_an_installer_that_builds_the_item_itself_still_gets_position_and_owner(): void
    {
        file_put_contents($this->root . '/Installer.php', <<<'PHP'
            <?php
            namespace Flute\Modules\Zzmenu;

            final class Installer extends \Flute\Core\Support\AbstractModuleInstaller
            {
                public function install(\Flute\Core\ModulesManager\ModuleInformation &$module): bool { return true; }
                public function uninstall(\Flute\Core\ModulesManager\ModuleInformation &$module): bool { return true; }
                public function getNavItem(): ?\Flute\Core\Database\Entities\NavbarItem
                {
                    $item = new \Flute\Core\Database\Entities\NavbarItem();
                    $item->title = 'Old way';
                    $item->url = '/zz-old-way';
                    $item->position = 1;

                    return $item;
                }
            }
            PHP);
        require $this->root . '/Installer.php';
        $last = NavbarItem::nextPosition();

        $install = new class extends ModuleInstall {
            public function installer(ModuleInformation $module): bool
            {
                return $this->runInstaller($module);
            }
        };
        self::assertTrue($install->installer($this->module(menu: false)));

        $item = NavbarItem::findOne(['url' => '/zz-old-way']);
        self::assertSame($last, $item->position);
        self::assertSame([$item->id], ModuleMenu::owned(self::KEY));
    }

    public function test_uninstall_takes_the_saved_settings_of_the_module_with_it(): void
    {
        app(ConfigurationService::class)->loadCustomConfig($this->root . '/Resources/config/zzmenu.php', 'zzmenu');
        app(ConfigurationService::class)->set('zzmenu.slug', 'zz-armory');
        app(ConfigurationService::class)->save();
        $saved = getenv('CONFIG_WRITE_DIRECTORY') . '/zzmenu.php';
        self::assertFileExists($saved);

        $uninstall = new class extends ModuleUninstall {
            public function forget(string $key): void
            {
                $this->forgetSettings($key);
            }
        };
        $uninstall->forget(self::KEY);

        self::assertFileDoesNotExist($saved);
    }

    public function test_the_item_is_for_signed_in_visitors_hidden_while_its_setting_is_off_and_named_by_the_setting(): void
    {
        $module = $this->module(extra: ['auth' => true, 'when' => 'zzmenu.enabled', 'titleKey' => 'zzmenu.name']);
        ModuleMenu::install($module);

        $item = NavbarItem::findOne(['url' => '/zz-arsenal/new']);
        self::assertTrue($item->visibleOnlyForLoggedIn);

        app(ModuleManager::class)->getActive()->put(self::KEY, $module);
        $tree = [
            ['id' => 0, 'title' => 'Home', 'children' => [['id' => $item->id, 'title' => 'Arsenal', 'children' => []]]],
            ['id' => $item->id, 'title' => 'Arsenal', 'children' => []],
        ];

        $config = app(ConfigurationService::class);
        $config->set('zzmenu.enabled', false);
        self::assertSame([['id' => 0, 'title' => 'Home', 'children' => []]], ModuleMenu::shape($tree));

        $config->set('zzmenu.enabled', true);
        self::assertSame('Arsenal', ModuleMenu::shape($tree)[1]['title'], 'no name saved: the item keeps its own');

        $config->set('zzmenu.name', 'Armory');
        $shown = ModuleMenu::shape($tree);
        self::assertSame('Armory', $shown[1]['title']);
        self::assertSame('Armory', $shown[0]['children'][0]['title']);

        app(ModuleManager::class)->getActive()->forget(self::KEY);
        self::assertSame(
            [['id' => 0, 'title' => 'Home', 'children' => []]],
            ModuleMenu::shape($tree),
            'a module that is not active takes its item away',
        );
    }

    public function test_a_list_declares_several_items_in_order_and_each_keeps_its_own_condition(): void
    {
        $module = new ModuleInformation(
            (string) json_encode([
                'name' => 'Zz menu',
                'menu' => [
                    ['title' => 'zzmenu.title', 'url' => '/{@zzmenu.slug:zz-arsenal}'],
                    ['title' => 'zzmenu.title', 'url' => 'no-slash'],
                    ['title' => 'zzmenu.title', 'url' => '/{@zzmenu.slug:zz-arsenal}/help', 'when' => 'zzmenu.help'],
                ],
            ]),
            self::KEY,
        );
        self::assertCount(2, $module->menu, 'a malformed item is left out');
        $last = NavbarItem::nextPosition();

        ModuleMenu::install($module);
        ModuleMenu::install($module);

        [$first, $help] = array_map(NavbarItem::findByPK(...), ModuleMenu::owned(self::KEY));
        self::assertSame(['/zz-arsenal', '/zz-arsenal/help'], [$first->url, $help->url]);
        self::assertSame([$last, $last + 1], [$first->position, $help->position]);

        app(ModuleManager::class)->getActive()->put(self::KEY, $module);
        app(ConfigurationService::class)->set('zzmenu.help', false);
        $tree = [
            ['id' => $first->id, 'title' => 'A', 'children' => []],
            ['id' => $help->id, 'title' => 'H', 'children' => []],
        ];
        self::assertSame([$first->id], array_column(ModuleMenu::shape($tree), 'id'));

        ModuleMenu::remove($module);
        self::assertSame([], NavbarItem::findAll(['url' => '/zz-arsenal/help']));
        self::assertSame([], ModuleMenu::owned(self::KEY));
    }

    public function test_a_failed_install_calls_uninstall_and_a_finished_one_calls_installed(): void
    {
        file_put_contents($this->root . '/Installer.php', <<<'PHP'
            <?php
            namespace Flute\Modules\Zzmenu;

            use Flute\Core\ModulesManager\ModuleInformation;

            final class Installer extends \Flute\Core\Support\AbstractModuleInstaller
            {
                public function install(ModuleInformation &$module): bool { $GLOBALS['zz_installer_calls'][] = 'install'; return true; }
                public function uninstall(ModuleInformation &$module): bool { $GLOBALS['zz_installer_calls'][] = 'uninstall'; return true; }
                public function installed(ModuleInformation $module): void { $GLOBALS['zz_installer_calls'][] = 'installed'; }
            }
            PHP);
        require $this->root . '/Installer.php';
        $GLOBALS['zz_installer_calls'] = [];
        $calls = &$GLOBALS['zz_installer_calls'];

        $module = $this->module();
        $manager = $this->createStub(ModuleManager::class);
        $manager->method('getModule')->willReturn($module);
        $manager->method('getActive')->willReturn(new \Illuminate\Support\Collection());
        $install = new class extends ModuleInstall {
            public bool $fails = true;

            public function run(ModuleInformation $module, ModuleManager $manager): bool
            {
                return $this->runInstall($module, $manager);
            }

            protected function initDb(ModuleInformation $moduleInformation): void
            {
                if ($this->fails) {
                    throw new \RuntimeException('no row');
                }
            }
        };

        try {
            $install->run($module, $manager);
            self::fail('the failure of the last step must reach the caller');
        } catch (\RuntimeException $e) {
            self::assertSame('no row', $e->getMessage());
        }
        self::assertSame(['install', 'uninstall'], $calls);
        self::assertSame([], ModuleMenu::owned(self::KEY), 'the item of the failed attempt is gone');
        self::assertNull(NavbarItem::findOne(['url' => '/zz-arsenal/new']));

        $calls = [];
        $install->fails = false;
        self::assertTrue($install->run($module, $manager));
        self::assertSame(['install', 'installed'], $calls);
        self::assertCount(1, ModuleMenu::owned(self::KEY));
    }

    /** @param array<string, mixed> $extra */
    private function module(bool $menu = true, array $extra = []): ModuleInformation
    {
        return new ModuleInformation((string) json_encode(['name' => 'Zz menu', 'dependencies' => ['flute' => '^2.0']]
        + (
            $menu
                ? [
                    'menu' =>
                        [
                            'title' => 'zzmenu.title',
                            'url' => '/{@zzmenu.slug:zz-arsenal}/new',
                            'icon' => 'tb.outline.sword',
                        ] + $extra,
                ] : []
        )), self::KEY);
    }
}
