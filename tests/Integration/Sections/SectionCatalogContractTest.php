<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Sections\Fields\SettingsValidator;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionCatalogContractTest extends IntegrationTestCase
{
    public function test_every_registered_section_honors_the_contract(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();

        $registry = $app->get(SectionRegistry::class);
        self::assertNotEmpty($registry->all(), 'Каталог пуст — провайдер не наполнил реестр');

        $validator = new SettingsValidator();

        foreach ($registry->all() as $key => $sectionClass) {
            // A module's block is that module's contract to keep; its tables may not even be in this database.
            if (str_starts_with($sectionClass, 'Flute\\Modules\\')) {
                continue;
            }

            self::assertGreaterThanOrEqual(1, $sectionClass::schemaVersion(), $key);
            $probe = $sectionClass::defaultSettings();
            self::assertSame(
                $probe,
                $sectionClass::migrateSettings($probe, $sectionClass::schemaVersion()),
                "{$key}: migrateSettings с актуальной версией должна быть identity",
            );

            $variants = $sectionClass::variants();
            self::assertGreaterThanOrEqual(1, count($variants), $key);
            self::assertLessThanOrEqual(4, count($variants), "{$key}: максимум 4 варианта (спека §2)");
            self::assertContains('default', $variants, $key);

            $clean = $validator->validate($sectionClass::defaultSettings(), $sectionClass::fields());

            $withJunk = $validator->validate(
                $sectionClass::defaultSettings() + ['__junk__' => 'x'],
                $sectionClass::fields(),
            );
            self::assertArrayNotHasKey('__junk__', $withJunk, $key);

            foreach ($variants as $variant) {
                // shown() false blocks never reach their view; a guest's balance view would read a null user.
                if (!$sectionClass::shown($clean, $variant)) {
                    continue;
                }

                $html = (string) view($sectionClass::view(), [
                    'type' => $key,
                    'settings' => $clean,
                    'data' => [],
                    'variant' => $variant,
                    'children' => [],
                ])->render();
                // ui.html and studio.component render nothing until the author supplies content.
                if (in_array($key, ['ui.html', 'studio.component'], true)) {
                    continue;
                }

                self::assertNotSame('', trim($html), "{$key}/{$variant}: пустой рендер");
            }
        }
    }
}
