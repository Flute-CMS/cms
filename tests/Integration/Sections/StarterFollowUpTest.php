<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Injection\Fragment;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Installer\Services\GameStarters;
use Flute\Core\Modules\Sections\Sections\ModuleBlocks;
use Flute\Core\Modules\Studio\Content\FreshDraft;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Starters\StarterApplier;
use Flute\Core\Modules\Studio\Starters\StarterFollowUp;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StarterFollowUpTest extends IntegrationTestCase
{
    #[Group('requires-modules')]
    public function test_a_module_installed_after_the_install_fills_the_pages_left_as_laid(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseInterface::class);
        $blocks = ModuleBlocks::all();
        $servers = array_values(array_filter(array_keys($blocks), static fn(string $key): bool => str_ends_with(
            $key,
            '.servers',
        )))[0] ?? null;
        if ($servers === null) {
            self::markTestSkipped('no installed module ships a server list block');
        }

        $pages = $db->table('section_pages')->select()->fetchAll();
        $layers = $db->table(SiteLayers::TABLE)->select()->fetchAll();
        $lastVersion = (int) $db->table('site_versions')->select()->max('id');
        $lastNav = (int) $db->table('navbar_items')->select()->max('id');
        $follow = $app->get(StarterFollowUp::class);

        try {
            self::blocks([]);
            $starters = $app->get(GameStarters::class);
            $applier = $app->get(StarterApplier::class);
            self::assertTrue($starters->apply('cs2'));
            self::assertTrue($starters->publish('cs2'));
            foreach (array_keys($applier->fingerprints('cs2') ?? []) as $role) {
                $role = (string) $role;
                self::assertNotContains($servers, self::types(self::page($applier, $role)->published), $role);
            }
            self::assertTrue($follow->isDue(), 'modules the install adds next are looked at');
            $written = $follow->run(true);
            self::assertSame([], $written, 'nothing came: nothing is written');

            self::blocks($blocks);
            $follow->markDue();
            $filled = $follow->run(true);
            self::assertNotEmpty($filled, 'the server list of the module lands where the starter puts one');
            foreach ($filled as $role) {
                $page = self::page($applier, $role);
                self::assertContains($servers, self::types($page->draft), $role);
                self::assertContains($servers, self::types($page->published), $role . ' is live');
            }

            $follow->markDue();
            $versions = $db->table('site_versions')->count();
            self::assertSame([], $follow->run(true));
            self::assertSame($versions, $db->table('site_versions')->count(), 'a second look takes no checkpoint');

            // The owner saved the page: it is theirs now, whatever the starter would make of it.
            $edited = self::page($applier, $filled[0]);
            $db->update('section_pages', ['revision' => new Fragment('revision + 1')], ['id' => $edited->id])->run();
            self::blocks([]);
            $follow->markDue();
            self::assertNotContains($filled[0], $follow->run(true));
            self::assertContains($servers, self::types(self::page($applier, $filled[0])->draft));
        } finally {
            self::blocks($blocks);
            $config = $app->get(ConfigurationService::class);
            $config->set('studio.starter_followup', null);
            $config->saveOne('studio');
            $ids = array_column($pages, 'id');
            $db
                ->table('section_pages')
                ->delete(['id' => ['NOT IN' => new \Cycle\Database\Injection\Parameter($ids)]])
                ->run();
            foreach ($pages as $row) {
                $db
                    ->table('section_pages')
                    ->update(array_diff_key($row, ['id' => 0]), ['id' => $row['id']])
                    ->run();
            }
            $db->delete(SiteLayers::TABLE)->run();
            foreach ($layers as $row) {
                $db->insert(SiteLayers::TABLE)->values($row)->run();
            }
            $db
                ->table('site_versions')
                ->delete(['id' => ['>' => $lastVersion]])
                ->run();
            $db
                ->table('navbar_items')
                ->delete(['id' => ['>' => $lastNav]])
                ->run();
        }
    }

    /** @param array<string, class-string> $blocks */
    private static function blocks(array $blocks): void
    {
        ( new \ReflectionProperty(ModuleBlocks::class, 'blocks') )->setValue(null, $blocks);
    }

    private static function page(StarterApplier $applier, string $role): SectionPage
    {
        $id = array_column($applier->plan('cs2') ?? [], 'page', 'role')[$role] ?? null;
        FreshDraft::forget();
        $page = SectionPage::query()->where('id', $id)->fetchOne();
        self::assertInstanceOf(SectionPage::class, $page);

        return $page;
    }

    /** @return list<string> */
    private static function types(?array $doc): array
    {
        return array_values(array_map(
            static fn(array $node): string => (string) ( $node['type'] ?? '' ),
            $doc['sections'] ?? [],
        ));
    }
}
