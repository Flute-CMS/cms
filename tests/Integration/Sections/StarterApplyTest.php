<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Injection\Fragment;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DocumentTranslations;
use Flute\Core\Modules\Studio\Content\FreshDraft;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Revisions\SiteVersions;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Starters\StarterApplier;
use Flute\Core\Modules\Studio\Starters\StarterCatalog;
use Flute\Core\Modules\Studio\Starters\StarterPartialException;
use Flute\Core\Modules\Studio\Starters\StarterSite;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * A starter lands in the draft only, behind a checkpoint that restores it exactly (flute_test, never dev).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StarterApplyTest extends IntegrationTestCase
{
    public function test_apply_writes_drafts_only_and_one_restore_undoes_it(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $layers = $app->get(SiteLayers::class);
        $versions = $app->get(SiteVersions::class);
        $db = $app->get(DatabaseInterface::class);
        $layerRows = $db->table(SiteLayers::TABLE)->select()->fetchAll();
        [$home, $madeHome] = self::home();

        $before = ['home' => $home->draft, 'published' => $home->published, 'theme' => $layers->get('theme')['draft']];
        $created = [];
        $checkpoint = 0;

        // The clone may already hold a contacts page from an earlier starter: then its draft is replaced, not created.
        $missing = array_filter(
            $app->get(StarterApplier::class)->plan('minecraft') ?? [],
            static fn(array $row): bool => $row['role'] === 'contacts' && $row['page'] === null,
        );

        try {
            $result = $app->get(StarterApplier::class)->apply('minecraft', ['home', 'contacts'], true);
            $checkpoint = $result['checkpoint'];

            self::assertGreaterThan(0, $checkpoint, 'a checkpoint comes first');
            self::assertTrue($result['theme']);
            self::assertSame(['home', 'contacts'], array_column($result['pages'], 'role'));

            FreshDraft::forget();
            $home = SectionPage::query()->where('id', $home->id)->fetchOne();
            self::assertSame($before['published'], $home->published, 'the live page is never touched');
            self::assertSame('st_home_1', $home->draft['sections'][0]['id']);
            self::assertArrayHasKey(
                DocumentTranslations::KEY,
                $home->draft,
                'the second language rides with the draft',
            );

            $theme = $layers->get('theme')['draft'];
            self::assertSame('flute.emerald', $theme['base']['preset'] ?? null);
            self::assertSame(
                $app->get(StarterApplier::class)->skin(
                    $app->get(StarterCatalog::class)->get('minecraft')['theme'] ?? [],
                ),
                $theme,
                'the starter theme lands as the draft',
            );

            foreach ($result['pages'] as $row) {
                if ($row['created']) {
                    $created[] = $row['page'];
                    $page = SectionPage::query()->where('id', $row['page'])->fetchOne();
                    self::assertNull($page->published, 'a new page stays unpublished');
                }
            }
            self::assertCount(count($missing), $created, 'only a page the site did not have is created');

            $restored = $versions->restore($checkpoint, static fn(): bool => true, true, false);
            self::assertNotNull($restored);

            FreshDraft::forget();
            $home = SectionPage::query()->where('id', $home->id)->fetchOne();
            // Restore goes through saveDraft, which normalizes: older block schemas gain their new fields.
            self::assertSame(
                $app->get(DocumentNormalizer::class)->normalize($before['home']),
                $home->draft,
                'one restore brings the page draft back exactly',
            );
            self::assertSame($before['theme'], $layers->get('theme')['draft'], '…and the theme draft ');
        } finally {
            foreach ($madeHome ? [...$created, $home->id] : $created as $id) {
                $db->table('section_pages')->delete(['id' => $id])->run();
            }
            self::restoreLayers($db, $layerRows);
            if ($checkpoint > 0) {
                $db
                    ->table('site_versions')
                    ->delete(['id' => ['>=' => $checkpoint]])
                    ->run();
            }
        }
    }

    public function test_a_live_page_keeps_its_address_over_an_older_draft_that_names_it(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $doc = static fn(string $slug): array => ['version' => 3, 'meta' => ['slug' => $slug], 'sections' => []];
        $made = [];

        try {
            foreach (['older draft' => null, 'live' => 'starter-live-page'] as $name => $slug) {
                $page = new SectionPage();
                $page->name = $name;
                $page->slug = $slug;
                $page->draft = $doc('starter-live-page');
                $page->published = $slug === null ? null : $doc($slug);
                $page->saveOrFail();
                $made[] = $page;
            }

            $targets = $app->get(StarterSite::class)->targets([['role' => 'x', 'slugs' => ['starter-live-page']]]);

            self::assertSame($made[1]->id, $targets['x']['page']);
        } finally {
            foreach ($made as $page) {
                $page->delete();
            }
        }
    }

    public function test_apply_and_publish_takes_live_only_what_it_wrote(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseInterface::class);
        $applier = $app->get(StarterApplier::class);
        $target =
            array_values(array_filter(
                $applier->plan('minecraft') ?? [],
                static fn(array $row): bool => $row['role'] === 'contacts',
            ))[0] ?? null;
        self::assertNotNull($target, 'the starter writes a contacts page');
        $layerRows = $db->table(SiteLayers::TABLE)->select()->fetchAll();
        [$home, $madeHome] = self::home();

        $saved = $target['page'] === null
            ? null
            : $db->table('section_pages')->select()->where('id', $target['page'])->fetchAll()[0];
        $homeLive = $home->published;
        $checkpoint = 0;
        $id = null;

        try {
            // Unpublished component edits of someone else would hold the publish back.
            $db->update(
                SiteLayers::TABLE,
                ['published_revision' => new Fragment('revision')],
                ['layer' => 'components'],
            )->run();
            $result = $applier->apply('minecraft', ['contacts'], false, true);
            $checkpoint = $result['checkpoint'];
            $id = $result['pages'][0]['page'];

            self::assertSame([], $result['held'], 'nothing of anyone else is in the way');
            self::assertGreaterThan($checkpoint, $result['published'], 'a publish version follows the checkpoint');
            FreshDraft::forget();
            $page = SectionPage::query()->where('id', $id)->fetchOne();
            self::assertNotNull($page->published, 'the written page went live');
            self::assertSame($page->draft['sections'], $page->published['sections']);
            $home = SectionPage::query()->where('id', $home->id)->fetchOne();
            self::assertSame($homeLive, $home->published, 'a page the starter did not write stays as it was');
        } finally {
            if ($saved === null && $id !== null) {
                $db->table('section_pages')->delete(['id' => $id])->run();
            } elseif (is_array($saved)) {
                $db
                    ->table('section_pages')
                    ->update(array_diff_key($saved, ['id' => 0]), ['id' => $saved['id']])
                    ->run();
            }
            if ($madeHome) {
                $db->table('section_pages')->delete(['id' => $home->id])->run();
            }
            self::restoreLayers($db, $layerRows);
            if ($checkpoint > 0) {
                $db
                    ->table('site_versions')
                    ->delete(['id' => ['>=' => $checkpoint]])
                    ->run();
            }
        }
    }

    public function test_components_need_their_right_and_a_refused_one_writes_nothing(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseInterface::class);
        $layers = $app->get(SiteLayers::class);
        $layerRows = $db->table(SiteLayers::TABLE)->select()->fetchAll();
        $dir = sys_get_temp_dir() . '/flute-starter-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $starter = static fn(string $html): string => (string) json_encode([
            'key' => 'x-components',
            'theme' => ['delta' => ['accent' => '#123456']],
            'components' => ['x-card' => ['label' => 'Card', 'html' => $html]],
            'pages' => [],
        ]);
        $applier = $app->get(StarterApplier::class);
        $theme = $layers->get('theme')['draft'];
        $last = (int) ( $db->table('site_versions')->select()->max('id') ?? 0 );

        try {
            file_put_contents($dir . '/x-components.json', $starter('<div>{{title}}</div>'));
            $app->get(StarterCatalog::class)->addDirectory($dir);

            $refused = false;
            try {
                $applier->apply('x-components', [], true, false, false);
            } catch (AccessDeniedHttpException) {
                $refused = true;
            }
            self::assertTrue($refused, 'components went in without their right');
            self::assertSame(
                $last,
                (int) ( $db->table('site_versions')->select()->max('id') ?? 0 ),
                'refused before the checkpoint',
            );

            file_put_contents($dir . '/x-components.json', $starter(''));
            $app->get(StarterCatalog::class)->addDirectory($dir);
            $this->expectException(\InvalidArgumentException::class);

            try {
                $applier->apply('x-components', [], true);
            } finally {
                FreshDraft::forget();
                self::assertSame($theme, $layers->get('theme')['draft'], 'nothing it wrote stays');
            }
        } finally {
            @unlink($dir . '/x-components.json');
            @rmdir($dir);
            self::restoreLayers($db, $layerRows);
            $db
                ->table('site_versions')
                ->delete(['id' => ['>' => $last]])
                ->run();
        }
    }

    public function test_a_failed_apply_takes_back_only_its_own_writes(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseInterface::class);
        $layers = $app->get(SiteLayers::class);
        $layerRows = $db->table(SiteLayers::TABLE)->select()->fetchAll();
        $dir = sys_get_temp_dir() . '/flute-starter-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents(
            $dir . '/x-rewind.json',
            (string) json_encode([
                'key' => 'x-rewind',
                'theme' => ['delta' => ['accent' => '#123456']],
                'frame' => ['header.layout' => 'centered'],
                'pages' => [],
            ]),
        );
        $app->get(StarterCatalog::class)->addDirectory($dir);
        $theme = $layers->get('theme')['draft'];
        $other = ['base' => [], 'delta' => ['accent' => '#654321']];
        $last = (int) ( $db->table('site_versions')->select()->max('id') ?? 0 );
        $concurrent = false;
        $applier = $app->get(StarterApplier::class);
        $app->get(SiteVersions::class);
        // Runs right after the theme write: another editor may save the theme here, then the apply fails.
        $app->bind(FrameSchema::class, new class($layers, $other, $concurrent) {
            public function __construct(
                private readonly SiteLayers $layers,
                private readonly array $other,
                private bool &$concurrent,
            ) {
            }

            public function theme(): string
            {
                if ($this->concurrent) {
                    $this->layers->write('theme', $this->other, $this->layers->get('theme')['revision']);
                }

                throw new \RuntimeException('boom');
            }
        });

        try {
            try {
                $applier->apply('x-rewind', [], true);
                self::fail('the apply did not fail');
            } catch (StarterPartialException) {
                self::fail('nothing of anyone else was in the way');
            } catch (\RuntimeException $e) {
                self::assertSame('boom', $e->getMessage());
            }
            FreshDraft::forget();
            self::assertSame($theme, $layers->get('theme')['draft'], 'its own write is taken back');

            $concurrent = true;
            try {
                $applier->apply('x-rewind', [], true);
                self::fail('the apply did not fail');
            } catch (StarterPartialException $e) {
                self::assertSame(['layer:theme'], $e->kept);
            }
            FreshDraft::forget();
            self::assertSame($other, $layers->get('theme')['draft'], 'the later save of another editor stays');
        } finally {
            @unlink($dir . '/x-rewind.json');
            @rmdir($dir);
            self::restoreLayers($db, $layerRows);
            $db
                ->table('site_versions')
                ->delete(['id' => ['>' => $last]])
                ->run();
        }
    }

    /**
     * The site's published home page, or one of the test's own when the site has none yet.
     *
     * @return array{0: SectionPage, 1: bool} the page, whether the test made it
     */
    private static function home(): array
    {
        $home = SectionPage::query()->where('slug', 'home')->fetchOne();
        if ($home instanceof SectionPage) {
            return [$home, false];
        }

        $doc = ['version' => 3, 'sections' => []];
        $home = new SectionPage();
        $home->name = 'PHPUnit home';
        $home->slug = 'home';
        $home->draft = $doc;
        $home->published = $doc;
        $home->publishedAt = new \DateTimeImmutable();
        $home->saveOrFail();

        return [$home, true];
    }

    /** @param list<array<string, mixed>> $rows the site's layers as they were before the test */
    private static function restoreLayers(DatabaseInterface $db, array $rows): void
    {
        $db->delete(SiteLayers::TABLE)->run();
        foreach ($rows as $row) {
            $db->insert(SiteLayers::TABLE)->values($row)->run();
        }
    }
}
