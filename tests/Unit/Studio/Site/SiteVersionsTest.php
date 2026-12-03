<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Inserts\InsertStore;
use Flute\Core\Modules\Studio\Revisions\SiteVersions;
use Flute\Core\Modules\Studio\Revisions\VersionStore;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
use Flute\Core\Modules\Studio\Texts\TextOverrides;
use Flute\Core\Modules\Translation\Services\TranslationService;
use Flute\Core\Theme\ThemeManager;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Studio\Skeleton\SkeletonThemes;

final class SiteVersionsTest extends FluteTestCase
{
    private DatabaseInterface $db;

    private SiteLayers $layers;

    private SiteVersions $versions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = SiteDatabase::make();
        $this->layers = new SiteLayers($this->db);
        $registry = new SectionRegistry();
        $this->versions = new SiteVersions(
            $this->db,
            $this->layers,
            new VersionStore($this->db),
            new TextOverrides($this->layers, new SiteView($this->layers), $this->createMock(TranslationService::class)),
            new InsertStore($this->layers, $registry, new DocumentNormalizer($registry), static fn(): bool => true),
        );
    }

    public function test_skeleton_round_trips_publish_and_restore_through_its_store(): void
    {
        $themes = new SkeletonThemes(self::createStub(ThemeManager::class));

        try {
            $registry = new SectionRegistry();
            $versions = new SiteVersions(
                $this->db,
                $this->layers,
                new VersionStore($this->db),
                new TextOverrides(
                    $this->layers,
                    new SiteView($this->layers),
                    $this->createMock(TranslationService::class),
                ),
                new InsertStore($this->layers, $registry, new DocumentNormalizer($registry), static fn(): bool => true),
                null,
                null,
                new SkeletonStore($this->layers, $themes->frame),
            );
            $store = new SkeletonStore($this->layers, $themes->frame);
            $publisher = new SitePublisher($this->db, $this->layers, null, null);
            $store->save('{{&main}}', '& { gap: 1rem }');
            $publisher->publish();
            $published = $publisher->history()[0]['id'];
            $store->save('<div class="x">{{&main}}</div>', '');

            $result = $versions->restore($published, static fn(): bool => true, true);

            self::assertSame([SkeletonStore::LAYER], $result['layers']);
            self::assertSame('{{&main}}', $store->draft()['template'] ?? null);
            self::assertSame('& { gap: 1rem }', $store->draft()['css'] ?? null);
        } finally {
            $themes->cleanup();
        }
    }

    public function test_restore_brings_a_published_version_back_into_the_draft_and_leaves_the_site_alone(): void
    {
        $publisher = new SitePublisher($this->db, $this->layers, null, null);
        $this->layers->write('theme', ['delta' => ['accent' => '#111']], 0);
        $this->layers->write('css', 'a{}', 0);
        $publisher->publish();
        $published = $publisher->history()[0]['id'];

        $this->layers->write('theme', ['delta' => ['accent' => '#222']], 1);
        $this->layers->write('css', 'b{}', 1);

        $result = $this->versions->restore($published, static fn(): bool => true, true);

        self::assertSame(['theme', 'css'], $result['layers']);
        self::assertSame(['delta' => ['accent' => '#111']], $this->layers->get('theme')['draft']);
        self::assertSame('a{}', $this->layers->get('css')['draft']);
        self::assertSame(['delta' => ['accent' => '#111']], $this->layers->get('theme')['published']);
        self::assertCount(2, $publisher->history(), 'a restore never publishes; it only adds its checkpoint');
    }

    public function test_the_checkpoint_taken_before_a_restore_undoes_it(): void
    {
        $this->layers->write('css', 'one{}', 0);
        $saved = $this->versions->checkpoint(SiteVersion::CHECKPOINT, 'One');
        $this->layers->write('css', 'two{}', 1);

        $result = $this->versions->restore($saved, static fn(): bool => true, true);
        self::assertSame('one{}', $this->layers->get('css')['draft']);

        $this->versions->restore($result['checkpoint'], static fn(): bool => true, true, false);
        self::assertSame('two{}', $this->layers->get('css')['draft']);
        self::assertSame(
            ['restore:' . $saved, ''],
            array_column($this->versions->store()->list(), 'note'),
            'the undo itself takes no second checkpoint',
        );
    }

    public function test_a_layer_the_editor_may_not_write_is_left_as_it_is(): void
    {
        $this->layers->write('theme', ['delta' => ['accent' => '#111']], 0);
        $this->layers->write('css', 'a{}', 0);
        $saved = $this->versions->checkpoint();
        $this->layers->write('theme', ['delta' => ['accent' => '#222']], 1);
        $this->layers->write('css', 'b{}', 1);

        $result = $this->versions->restore($saved, static fn(string $layer): bool => $layer === 'css', true);

        self::assertSame(['css'], $result['layers']);
        self::assertSame(['delta' => ['accent' => '#222']], $this->layers->get('theme')['draft']);
        self::assertSame(['layer:theme'], $result['skipped'], 'the answer says what did not come back');
        self::assertSame(
            ['layer:theme' => \Flute\Core\Modules\Studio\Revisions\SiteVersions::DENIED],
            $result['reasons'],
        );
    }

    public function test_restoring_a_version_equal_to_the_draft_writes_nothing_and_takes_no_checkpoint(): void
    {
        $this->layers->write('css', 'a{}', 0);
        $saved = $this->versions->checkpoint();

        $result = $this->versions->restore($saved, static fn(): bool => true, true);

        self::assertSame(0, $result['checkpoint']);
        self::assertSame([], $result['layers']);
        self::assertCount(1, $this->versions->store()->list());
    }

    public function test_changes_names_only_the_asked_layers_a_restore_would_rewrite(): void
    {
        $this->layers->write('scripts', 'one()', 0);
        $this->layers->write('css', 'a{}', 0);
        $saved = $this->versions->checkpoint();

        self::assertSame([], $this->versions->changes($saved, ['scripts', 'skeleton']));

        $this->layers->write('scripts', 'two()', 1);
        $this->layers->write('css', 'b{}', 1);

        self::assertSame(['scripts'], $this->versions->changes($saved, ['scripts', 'skeleton']));
        self::assertSame([], $this->versions->changes($saved + 99, ['scripts']));
    }

    public function test_restoring_a_missing_version_answers_null_and_writes_nothing(): void
    {
        self::assertNull($this->versions->restore(404, static fn(): bool => true, true));
        self::assertSame([], $this->versions->store()->list());
    }

    public function test_the_automatic_checkpoint_skips_a_draft_that_did_not_change(): void
    {
        $this->layers->write('css', 'a{}', 0);

        self::assertGreaterThan(0, $this->versions->auto('ai'));
        self::assertSame(0, $this->versions->auto('ai'));

        $this->layers->write('css', 'b{}', 1);
        self::assertGreaterThan(0, $this->versions->auto('ai'));
    }

    public function test_a_frozen_version_renders_its_own_layers(): void
    {
        $this->layers->write('css', 'old{}', 0);
        $saved = $this->versions->checkpoint();
        $this->layers->write('css', 'new{}', 1);

        $frozen = $this->versions->frozen($saved);

        self::assertNotNull($frozen);
        self::assertSame('old{}', $frozen->layer('css'));
        self::assertFalse($frozen->shared);
        self::assertSame('new{}', $this->versions->frozenDraft()->layer('css'));
        self::assertNull($this->versions->frozen(404));
    }
}
