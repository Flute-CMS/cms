<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\AdminPackageFactory;
use Flute\Admin\Packages\Structure\Handlers\SaveStructureAction;
use Flute\Admin\Packages\Structure\Pages\StructurePage;
use Flute\Admin\Packages\Translations\Handlers\SaveTranslationsAction;
use Flute\Admin\Packages\Translations\Support\TranslationRows;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The saves whose permission depends on what is posted (a structure zone, a translation source) gate inside
 * their handler, so the descriptor walk lists them as open: here a viewer (`admin` + every `*.view`) is refused
 * by the handler itself and a holder of every permission gets past the gate.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminDynamicSaveGatesTest extends IntegrationTestCase
{
    public function test_structure_save_refuses_a_viewer_in_both_zones(): void
    {
        [$viewer, $holder] = $this->actors();
        // An untitled new row fails validation, so a holder stops right after the gate and nothing is written.
        $input = static fn(string $zone): array => ['zone' => $zone, 'tree' => '[{"id":"n1"}]'];

        foreach ([StructurePage::ZONE_NAV, StructurePage::ZONE_FOOT] as $zone) {
            self::assertSame(
                __('def.access_denied'),
                $this->toast(( new SaveStructureAction() )($viewer->withInput($input($zone)))),
                "{$zone} zone",
            );
            self::assertSame(
                __('admin-structure.messages.fix_errors'),
                $this->toast(( new SaveStructureAction() )($holder->withInput($input($zone)))),
                "{$zone} zone",
            );
        }
    }

    public function test_a_viewer_sees_no_translation_source_and_its_save_writes_nothing(): void
    {
        [$viewer, $holder] = $this->actors();

        foreach (['content', 'interface'] as $scope) {
            self::assertSame([], TranslationRows::sources($viewer, $scope), $scope);
            self::assertNotSame([], TranslationRows::sources($holder, $scope), $scope);
        }

        $rows = TranslationRows::all($holder);
        self::assertNotSame([], $rows);
        $row = $rows[0];
        [$source, $id] = explode(':', $row['key'], 2);
        $locale = array_key_first($row['map']) ?? 'en';

        try {
            ( new SaveTranslationsAction() )($viewer->withInput([
                't' => [$row['key'] => [$locale => 'phpunit-' . bin2hex(random_bytes(4))]],
            ]));
        } finally {
            $after = array_column(TranslationRows::all($holder), 'map', 'key')[$row['key']] ?? null;
            if ($after !== $row['map']) {
                TranslationRows::sources($holder)[$source]->write($id, $row['map']);
            }
        }

        self::assertSame($row['map'], $after);
    }

    /**
     * @return array{PageContext, PageContext}
     */
    private function actors(): array
    {
        $this->bootApp('/admin');
        // The panel initializes its packages (and so the translation sources) only for a signed-in admin.
        $packages = app(AdminPackageFactory::class);
        $packages->loadPackagesFromDirectory();
        $packages->initializePackages();
        $catalog = app(PermissionRegistry::class)->names();
        $views = array_values(array_filter(
            $catalog,
            static fn(string $p): bool => $p === 'admin' || str_ends_with($p, '.view'),
        ));

        return [
            new PageContext([], [], static fn(array $p): bool => array_diff($p, $views) === []),
            new PageContext([], [], static fn(array $p): bool => array_diff($p, $catalog) === []),
        ];
    }

    private function toast(ActionResult $result): ?string
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === 'flute:toast') {
                return $operation['payload']['message'];
            }
        }

        return null;
    }
}
