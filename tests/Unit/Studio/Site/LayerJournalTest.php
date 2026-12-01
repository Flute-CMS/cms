<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use PHPUnit\Framework\TestCase;

final class LayerJournalTest extends TestCase
{
    private DatabaseInterface $db;

    protected function setUp(): void
    {
        $this->db = SiteDatabase::make();
    }

    public function test_a_fresh_journal_recalls_what_another_request_wrote(): void
    {
        ( new LayerJournal(true, $this->db) )->remember('page.7', 3, ['sections' => [['type' => 'hero', 'w' => 1.0]]]);
        ( new LayerJournal(true, $this->db) )->remember('css', 2, '.a{color:red}');

        // A new instance has no in-process memo: the same position as a request after cache:clear.
        $later = new LayerJournal(true, $this->db);

        self::assertSame(['sections' => [['type' => 'hero', 'w' => 1.0]]], $later->recall('page.7', 3));
        self::assertSame('.a{color:red}', $later->recall('css', 2));
        self::assertNull($later->recall('page.7', 4));
    }

    public function test_site_layer_undo_survives_a_new_request(): void
    {
        $layers = new SiteLayers($this->db, new LayerJournal(true, $this->db));
        $layers->write('theme', ['accent' => 'blue'], 0);
        $layers->write('theme', ['accent' => 'red'], 1);

        $fresh = new SiteLayers($this->db, new LayerJournal(true, $this->db));

        self::assertSame(['accent' => 'blue'], $fresh->recall('theme', 1));
        self::assertSame(['accent' => 'red'], $fresh->recall('theme', 2));
    }

    public function test_a_rewrite_of_the_same_revision_keeps_one_row_with_the_last_content(): void
    {
        $journal = new LayerJournal(true, $this->db);
        $journal->remember('zone.header', 5, ['a' => 1]);
        $journal->remember('zone.header', 5, ['a' => 2]);

        self::assertSame(1, $this->rows('zone.header'));
        self::assertSame(['a' => 2], ( new LayerJournal(true, $this->db) )->recall('zone.header', 5));
    }

    public function test_rows_older_than_the_ttl_are_neither_read_nor_kept(): void
    {
        $this->db
            ->insert(LayerJournal::TABLE)
            ->values([
                'layer' => 'page.1',
                'revision' => 1,
                'draft' => '{"old":true}',
                'created_at' => new \DateTimeImmutable('-' . ( LayerJournal::TTL + 60 ) . ' seconds'),
            ])
            ->run();

        self::assertNull(( new LayerJournal(true, $this->db) )->recall('page.1', 1));

        ( new LayerJournal(true, $this->db) )->remember('page.2', 1, ['new' => true]);

        self::assertSame(0, $this->rows('page.1'));
    }

    public function test_each_layer_keeps_at_most_keep_revisions(): void
    {
        $journal = new LayerJournal(true, $this->db);

        for ($revision = 1; $revision <= ( LayerJournal::KEEP + 10 ); $revision++) {
            $journal->remember('page.3', $revision, ['r' => $revision]);
        }

        $journal->remember('page.4', 1, ['other' => true]);
        $fresh = new LayerJournal(true, $this->db);

        self::assertSame(LayerJournal::KEEP, $this->rows('page.3'));
        self::assertNull($fresh->recall('page.3', 10));
        self::assertSame(['r' => 11], $fresh->recall('page.3', 11));
        self::assertSame(1, $this->rows('page.4'));
    }

    public function test_an_oversized_draft_is_not_journaled(): void
    {
        ( new LayerJournal(true, $this->db) )->remember('css', 9, str_repeat('x', LayerJournal::MAX_BYTES));

        self::assertSame(0, $this->rows('css'));
    }

    public function test_an_unshared_journal_never_touches_the_database(): void
    {
        $journal = new LayerJournal(false, $this->db);
        $journal->remember('theme', 1, ['x' => 1]);

        self::assertSame(['x' => 1], $journal->recall('theme', 1));
        self::assertSame(0, $this->rows('theme'));
    }

    private function rows(string $layer): int
    {
        return (int) $this->db->select()->from(LayerJournal::TABLE)->where('layer', $layer)->count();
    }
}
