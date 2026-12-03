<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Tests\Support\FluteTestCase;

final class SiteLayersTest extends FluteTestCase
{
    public function test_missing_layer_reads_as_an_empty_clean_draft(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());

        self::assertSame(
            ['draft' => [], 'published' => null, 'revision' => 0, 'publishedRevision' => 0],
            $layers->get('theme'),
        );
        self::assertSame('', $layers->get('css')['draft']);
        self::assertSame([], $layers->dirty());
    }

    public function test_write_bumps_the_revision_and_marks_the_layer_dirty(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());

        self::assertSame(1, $layers->write('theme', ['accent' => '#fff'], 0));
        self::assertSame(2, $layers->write('theme', ['accent' => '#000'], 1));

        self::assertSame(['accent' => '#000'], $layers->get('theme')['draft']);
        self::assertSame(['theme'], $layers->dirty());
    }

    public function test_stale_revision_is_refused(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $layers->write('theme', ['a' => 1], 0);

        $this->expectException(StaleRevisionException::class);
        $layers->write('theme', ['a' => 2], 0);
    }

    public function test_first_write_with_a_wrong_revision_is_refused(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());

        $this->expectException(StaleRevisionException::class);
        $layers->write('theme', ['a' => 1], 3);
    }

    public function test_layers_have_independent_revisions(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $layers->write('theme', ['a' => 1], 0);

        self::assertSame(1, $layers->write('texts', ['ru' => ['x' => 'y']], 0));
        self::assertSame(1, $layers->get('theme')['revision']);
        self::assertSame(2, $layers->write('theme', ['a' => 2], 1));
    }

    public function test_css_layer_holds_a_string(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $layers->write('css', 'body{color:red}', 0);

        self::assertSame('body{color:red}', $layers->get('css')['draft']);
        self::assertSame('body{color:red}', $layers->drafts()['css']);
    }

    public function test_unknown_layer_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ( new SiteLayers(SiteDatabase::make()) )->write('areas', [], 0);
    }

    public function test_published_snapshot_reads_every_layer_at_once(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $layers->write('theme', ['a' => 1], 0);
        $layers->publish('theme', ['a' => 1, '_css' => 'abc'], 1);

        $published = $layers->published();

        self::assertSame(['a' => 1, '_css' => 'abc'], $published['layers']['theme']);
        self::assertSame('', $published['layers']['css']);
        self::assertSame([], $published['layers']['texts']);
        self::assertSame([], $layers->dirty());
    }

    public function test_every_draft_can_be_recalled_by_its_revision(): void
    {
        $layers = new SiteLayers(SiteDatabase::make(), new LayerJournal(false));
        $layers->write('theme', ['a' => 1], 0);
        $layers->write('theme', ['a' => 2], 1);

        self::assertSame([], $layers->recall('theme', 0), 'the draft before the first write');
        self::assertSame(['a' => 1], $layers->recall('theme', 1));
        self::assertSame(['a' => 2], $layers->recall('theme', 2));
        self::assertNull($layers->recall('theme', 9));
        self::assertNull($layers->recall('css', 1));
    }

    public function test_writes_made_inside_once_land_as_one_revision_or_not_at_all(): void
    {
        $layers = new SiteLayers(SiteDatabase::make(), new LayerJournal(false));
        $layers->write('theme', ['a' => 1], 0);

        $seen = $layers->once('theme', static function () use ($layers): array {
            $revision = $layers->write('theme', ['a' => 2], 1);
            $revision = $layers->write('theme', ['a' => 3], $revision);
            $layers->write('css', 'a{}', 0);

            return $layers->get('theme');
        });

        self::assertSame(['a' => 3], $seen['draft'], 'the work reads its own writes');
        self::assertSame(2, $layers->get('theme')['revision'], 'one revision for the whole patch');
        self::assertSame(['a' => 3], $layers->get('theme')['draft']);
        self::assertSame(['a' => 1], $layers->recall('theme', 1), 'and one journal step back');
        self::assertSame(1, $layers->get('css')['revision']);

        $caught = null;
        try {
            $layers->once('theme', static function () use ($layers): void {
                $layers->write('theme', ['a' => 4], 2);

                throw new \RuntimeException('midway');
            });
        } catch (\RuntimeException $e) {
            $caught = $e;
        }
        self::assertSame('midway', $caught?->getMessage(), 'the failure must surface');
        self::assertSame(['a' => 3], $layers->get('theme')['draft'], 'nothing of a failed patch is kept');
        self::assertSame(2, $layers->get('theme')['revision']);

        // Someone else wrote meanwhile: the single write is refused whole.
        $other = new SiteLayers(self::database($layers));

        try {
            $layers->once('theme', static function () use ($layers, $other): void {
                $layers->write('theme', ['a' => 5], 2);
                $other->write('theme', ['a' => 'theirs'], 2);
                $layers->write('theme', ['a' => 6], 3);
            });
            self::fail('a stale patch went through');
        } catch (StaleRevisionException) {
            self::assertSame(['a' => 'theirs'], $layers->get('theme')['draft']);
        }
    }

    private static function database(SiteLayers $layers): \Cycle\Database\DatabaseInterface
    {
        return ( new \ReflectionProperty($layers, 'db') )->getValue($layers);
    }

    public function test_a_refused_write_is_not_journaled(): void
    {
        $layers = new SiteLayers(SiteDatabase::make(), new LayerJournal(false));
        $layers->write('theme', ['a' => 1], 0);

        $caught = null;
        try {
            $layers->write('theme', ['a' => 'stale'], 0);
        } catch (StaleRevisionException $e) {
            $caught = $e;
        }
        self::assertInstanceOf(StaleRevisionException::class, $caught, 'a stale write went through');
        self::assertSame(['a' => 1], $layers->get('theme')['draft']);

        self::assertSame(['a' => 1], $layers->recall('theme', 1));
        self::assertSame([], $layers->recall('theme', 0));
    }

    public function test_without_a_journal_nothing_is_recalled(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $layers->write('theme', ['a' => 1], 0);

        self::assertNull($layers->recall('theme', 1));
    }
}
