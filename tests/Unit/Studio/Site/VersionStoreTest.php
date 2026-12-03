<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Modules\Studio\Revisions\VersionChain;
use Flute\Core\Modules\Studio\Revisions\VersionStore;
use Flute\Core\Modules\Studio\Revisions\VersionSummary;
use Flute\Tests\Support\FluteTestCase;

final class VersionStoreTest extends FluteTestCase
{
    private DatabaseInterface $db;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = SiteDatabase::make();
    }

    public function test_a_version_keeps_the_whole_site_and_says_what_changed(): void
    {
        $store = new VersionStore($this->db);
        $first = $store->record(SiteVersion::PUBLISH, self::state(['a' => 1], self::doc(['hero' => 'Hi'])));
        $second = $store->record(SiteVersion::PUBLISH, self::state(['a' => 2], self::doc([
            'hero' => 'Hello',
            'faq' => 'Q',
        ])));

        $list = $store->list();

        self::assertSame([$second, $first], array_column($list, 'id'));
        self::assertTrue($list[1]['summary']['first']);
        self::assertSame(['theme' => 1], $list[0]['summary']['layers']);
        self::assertSame(
            [['id' => 3, 'name' => 'Home', 'blocks' => 2, 'state' => 'changed']],
            $list[0]['summary']['pages'],
        );
        self::assertSame(['delta' => ['a' => 1]], $store->state($first)['layers']['theme']);
        self::assertNull($store->state(999));
    }

    public function test_a_checkpoint_is_compared_with_the_version_just_before_it_and_a_publish_with_the_last_publish(): void
    {
        $store = new VersionStore($this->db);
        $store->record(SiteVersion::PUBLISH, self::state(['a' => 1]));
        $store->record(SiteVersion::CHECKPOINT, self::state(['a' => 5]), [], '', 'Before');
        $publish = $store->record(SiteVersion::PUBLISH, self::state(['a' => 5]));

        $rows = $store->list();

        self::assertSame('Before', $rows[1]['name']);
        self::assertSame(SiteVersion::CHECKPOINT, $rows[1]['kind']);
        self::assertSame(['theme' => 1], $rows[1]['summary']['layers']);
        self::assertSame($publish, $rows[0]['id']);
        self::assertSame(
            ['theme' => 1],
            $rows[0]['summary']['layers'],
            'the publish is measured against the last publish',
        );
    }

    public function test_retention_trims_unnamed_versions_and_keeps_every_named_one(): void
    {
        $store = new VersionStore($this->db, 2);
        $named = $store->record(SiteVersion::CHECKPOINT, self::state(['a' => 0]), [], '', 'Keep me');

        for ($i = 1; $i <= 5; $i++) {
            $store->record(SiteVersion::PUBLISH, self::state(['a' => $i]));
        }

        $ids = array_column($store->list(), 'id');

        self::assertCount(3, $ids);
        self::assertContains($named, $ids);
    }

    public function test_automatic_versions_are_trimmed_apart_and_named_ones_never(): void
    {
        $store = new VersionStore($this->db, 2);
        $publish = $store->record(SiteVersion::PUBLISH, self::state(['a' => 0]));

        for ($i = 1; $i <= 4; $i++) {
            $store->record(SiteVersion::AUTO, self::state(['a' => $i]), [], 'starter:x', 'Before starter ' . $i);
            $store->record(SiteVersion::CHECKPOINT, self::state(['a' => $i]), [], '', 'Mine ' . $i);
        }

        $rows = $store->list();

        self::assertContains($publish, array_column($rows, 'id'), 'automatic versions never push out a publish');
        self::assertSame(
            ['Mine 4', 'Before starter 4', 'Mine 3', 'Before starter 3', 'Mine 2', 'Mine 1', ''],
            array_column($rows, 'name'),
            'a version a person named is never trimmed',
        );
    }

    public function test_a_version_stores_only_the_pages_it_changed_and_reads_back_the_whole_site(): void
    {
        $store = new VersionStore($this->db);
        $home = ['name' => 'Home', 'doc' => self::doc(['hero' => 'Hi'])];
        $faq = ['name' => 'FAQ', 'doc' => self::doc(['q' => 'Q'])];
        $first = $store->record(SiteVersion::PUBLISH, ['layers' => [], 'docs' => [3 => $home, 4 => $faq]]);
        $edited = ['name' => 'Home', 'doc' => self::doc(['hero' => 'Hello'])];
        $second = $store->record(SiteVersion::PUBLISH, ['layers' => [], 'docs' => [3 => $edited, 4 => $faq]]);
        $third = $store->record(SiteVersion::PUBLISH, ['layers' => [], 'docs' => [3 => $edited]]);

        self::assertSame([3], array_keys(self::stored($this->db, $second)['docs']));
        self::assertSame([], self::stored($this->db, $third)['docs']);
        self::assertSame([3 => $home, 4 => $faq], $store->state($first)['docs']);
        self::assertSame([3 => $edited, 4 => $faq], $store->state($second)['docs']);
        self::assertSame([3 => $edited], $store->state($third)['docs']);
        self::assertSame([3 => $edited], $store->latest(true)['docs']);
        self::assertArrayNotHasKey('base', $store->state($second));
    }

    public function test_the_list_reads_its_own_columns_and_an_older_row_from_the_snapshot(): void
    {
        $this->db
            ->insert('site_versions')
            ->values([
                'created_at' => new \DateTimeImmutable(),
                'kind' => SiteVersion::PUBLISH,
                'note' => '',
                'snapshot' => (string) json_encode([
                    'layers' => [],
                    'changed' => ['theme'],
                    'summary' => ['first' => true],
                ]),
            ])
            ->run();
        $store = new VersionStore($this->db);
        $id = $store->record(SiteVersion::PUBLISH, self::state(['a' => 1], self::doc(['hero' => 'Hi'])), ['theme']);
        $this->db->update('site_versions', ['snapshot' => '{}'], ['id' => $id])->run();

        $list = $store->list();

        self::assertSame([['theme'], ['theme']], array_column($list, 'layers'));
        self::assertSame(['theme' => 1], $list[0]['summary']['layers'], 'the new row is listed without its snapshot');
        self::assertSame(['first' => true], $list[1]['summary']);
    }

    public function test_a_version_written_with_every_document_still_reads_as_it_is(): void
    {
        $doc = ['name' => 'Home', 'doc' => self::doc(['hero' => 'Old'])];
        $this->db
            ->insert('site_versions')
            ->values([
                'created_at' => new \DateTimeImmutable(),
                'kind' => SiteVersion::PUBLISH,
                'note' => '',
                'snapshot' => (string) json_encode(['layers' => [], 'docs' => ['3' => $doc], 'changed' => []]),
            ])
            ->run();
        $store = new VersionStore($this->db);
        $old = (int) $this->db->select()->from('site_versions')->max('id');
        $next = $store->record(SiteVersion::PUBLISH, ['layers' => [], 'docs' => [3 => $doc, 5 => $doc]]);

        self::assertSame([3 => $doc], $store->state($old)['docs']);
        self::assertSame([5], array_keys(self::stored($this->db, $next)['docs']));
        self::assertSame([3 => $doc, 5 => $doc], $store->state($next)['docs']);
    }

    public function test_trimming_the_base_of_a_kept_version_writes_its_documents_into_it(): void
    {
        $store = new VersionStore($this->db, 2);
        $ids = [];
        foreach (['A', 'B', 'C', 'D'] as $title) {
            $ids[$title] = $store->record(SiteVersion::PUBLISH, [
                'layers' => [],
                'docs' => [
                    3 => ['name' => 'Home', 'doc' => self::doc(['hero' => $title])],
                    4 => ['name' => 'FAQ', 'doc' => self::doc(['q' => 'Q'])],
                ],
            ]);
        }

        self::assertNull($store->state($ids['B']));
        self::assertSame([3, 4], array_keys(self::stored($this->db, $ids['C'])['docs']));
        self::assertSame([3, 4], array_keys($store->state($ids['D'])['docs']));
        self::assertSame(self::doc(['hero' => 'D']), $store->state($ids['D'])['docs'][3]['doc']);
    }

    public function test_every_tenth_version_of_a_chain_holds_every_document(): void
    {
        $store = new VersionStore($this->db);
        $page = ['name' => 'FAQ', 'doc' => self::doc(['q' => 'Q'])];
        $ids = [];
        for ($i = 0; $i < 11; $i++) {
            $ids[] = $store->record(SiteVersion::CHECKPOINT, [
                'layers' => [],
                'docs' => [
                    3 => ['name' => 'Home', 'doc' => self::doc(['hero' => (string) $i])],
                    4 => $page,
                ],
            ]);
        }

        self::assertSame([3], array_keys(self::stored($this->db, $ids[9])['docs']));
        self::assertSame([3, 4], array_keys(self::stored($this->db, $ids[10])['docs']));
        self::assertSame($page, $store->state($ids[9])['docs'][4]);
    }

    public function test_two_checkpoints_on_one_base_both_read_whole_after_retention_drops_it(): void
    {
        $store = new VersionStore($this->db, 2);
        $faq = ['name' => 'FAQ', 'doc' => self::doc(['q' => 'Q'])];
        $site = static fn(string $hero): array => [
            'layers' => [],
            'docs' => [3 => ['name' => 'Home', 'doc' => self::doc(['hero' => $hero])], 4 => $faq],
        ];
        $first = $store->record(SiteVersion::CHECKPOINT, $site('A'));

        // Both requests read the same newest row before either writes.
        $chain = new VersionChain($this->db);
        $left = $chain->delta(SiteVersion::CHECKPOINT, $site('B'));
        $right = $chain->delta(SiteVersion::CHECKPOINT, $site('C'));
        $forks = [];
        foreach ([$left, $right] as $snapshot) {
            $forks[] = (int) $this->db
                ->insert('site_versions')
                ->values([
                    'created_at' => new \DateTimeImmutable(),
                    'note' => '',
                    'kind' => SiteVersion::CHECKPOINT,
                    'snapshot' => VersionChain::encode($snapshot),
                ])
                ->run();
        }
        self::assertSame($first, self::stored($this->db, $forks[1])['base']);

        $last = $store->record(SiteVersion::CHECKPOINT, $site('D'));

        self::assertNull($store->state($first));
        self::assertNull($store->state($forks[0]));
        self::assertSame($faq, $store->state($forks[1])['docs'][4] ?? null);
        self::assertSame(self::doc(['hero' => 'C']), $store->state($forks[1])['docs'][3]['doc']);
        self::assertSame($faq, $store->state($last)['docs'][4] ?? null);
    }

    public function test_every_kept_version_reads_whole_while_retention_walks_a_long_chain(): void
    {
        $store = new VersionStore($this->db, 3);
        $faq = ['name' => 'FAQ', 'doc' => self::doc(['q' => 'Q'])];
        $ids = [];
        for ($i = 0; $i < 25; $i++) {
            $ids[] = $store->record(( $i % 4 ) === 3 ? SiteVersion::AUTO : SiteVersion::CHECKPOINT, [
                'layers' => [],
                'docs' => [3 => ['name' => 'Home', 'doc' => self::doc(['hero' => (string) $i])], 4 => $faq],
            ]);

            foreach ($ids as $n => $id) {
                $state = $store->state($id);
                if ($state !== null) {
                    self::assertSame($faq, $state['docs'][4] ?? null, "version {$n} after write {$i}");
                    self::assertSame(self::doc(['hero' => (string) $n]), $state['docs'][3]['doc']);
                }
            }
        }
    }

    public function test_publishes_pushing_out_a_checkpoint_leave_the_automatic_version_built_on_it_whole(): void
    {
        $store = new VersionStore($this->db, 2);
        $faq = ['name' => 'FAQ', 'doc' => self::doc(['q' => 'Q'])];
        $checkpoint = $store->record(SiteVersion::CHECKPOINT, [
            'layers' => [],
            'docs' => [3 => ['name' => 'Home', 'doc' => self::doc(['hero' => 'A'])], 4 => $faq],
        ]);
        $auto = $store->record(SiteVersion::AUTO, [
            'layers' => [],
            'docs' => [3 => ['name' => 'Home', 'doc' => self::doc(['hero' => 'B'])], 4 => $faq],
        ]);
        self::assertSame($checkpoint, self::stored($this->db, $auto)['base']);

        foreach (['P', 'Q'] as $hero) {
            $store->record(SiteVersion::PUBLISH, [
                'layers' => [],
                'docs' => [3 => [
                    'name' => 'Home',
                    'doc' => self::doc([
                        'hero' => $hero,
                    ]),
                ]],
            ]);
        }

        self::assertNull($store->state($checkpoint));
        self::assertSame($faq, $store->state($auto)['docs'][4] ?? null);
    }

    public function test_retention_finds_the_rows_built_on_every_trimmed_version_in_one_scan(): void
    {
        $site = static fn(string $hero): array => [
            'layers' => [],
            'docs' => [3 => ['name' => 'Home', 'doc' => self::doc(['hero' => $hero])]],
        ];
        $wide = new VersionStore($this->db, 10);
        $publish = 0;
        foreach (['P1', 'P2', 'P3', 'P4'] as $hero) {
            $publish = $wide->record(SiteVersion::PUBLISH, $site($hero));
        }
        foreach (['A1', 'A2', 'A3', 'A4'] as $hero) {
            $wide->record(SiteVersion::AUTO, $site($hero));
        }

        $scans = 0;
        $driver = $this->db->getDriver();
        self::assertInstanceOf(\Cycle\Database\Driver\Driver::class, $driver);
        $driver->setLogger(new class($scans) extends \Psr\Log\AbstractLogger {
            public function __construct(
                private int &$scans,
            ) {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->scans += (int) str_contains((string) $message, ' LIKE ');
            }
        });
        $auto = ( new VersionStore($this->db, 1) )->record(SiteVersion::AUTO, $site('A5'));

        self::assertSame(1, $scans);
        self::assertSame(2, (int) $this->db->select()->from('site_versions')->count());
        $store = new VersionStore($this->db);
        self::assertSame(self::doc(['hero' => 'P4']), $store->state($publish)['docs'][3]['doc'] ?? null);
        self::assertSame(self::doc(['hero' => 'A5']), $store->state($auto)['docs'][3]['doc'] ?? null);
    }

    public function test_a_version_whose_base_is_gone_reads_as_gone_and_the_next_one_is_written_whole(): void
    {
        $store = new VersionStore($this->db);
        $faq = ['name' => 'FAQ', 'doc' => self::doc(['q' => 'Q'])];
        $site = static fn(string $hero): array => [
            'layers' => [],
            'docs' => [3 => ['name' => 'Home', 'doc' => self::doc(['hero' => $hero])], 4 => $faq],
        ];
        $first = $store->record(SiteVersion::CHECKPOINT, $site('A'));
        $second = $store->record(SiteVersion::CHECKPOINT, $site('B'));
        $this->db->delete('site_versions')->where('id', $first)->run();

        self::assertNull($store->state($second));

        $third = $store->record(SiteVersion::CHECKPOINT, $site('C'));

        self::assertArrayNotHasKey('base', self::stored($this->db, $third));
        self::assertSame($faq, $store->state($third)['docs'][4] ?? null);
    }

    public function test_an_empty_name_is_no_name(): void
    {
        $store = new VersionStore($this->db);
        $store->record(SiteVersion::CHECKPOINT, self::state([]), [], '', '   ');

        self::assertSame('', $store->list()[0]['name']);
    }

    public function test_block_changes_count_nested_blocks_and_the_page_meta(): void
    {
        $before = [
            'meta' => ['title' => 'A'],
            'sections' => [
                [
                    'id' => 'row',
                    'type' => 'ui.row',
                    'children' => [['id' => 'x', 'type' => 'ui.text', 'settings' => ['t' => 1]]],
                ],
            ],
        ];
        $now = [
            'meta' => ['title' => 'B'],
            'sections' => [
                [
                    'id' => 'row',
                    'type' => 'ui.row',
                    'children' => [['id' => 'x', 'type' => 'ui.text', 'settings' => ['t' => 2]]],
                ],
            ],
        ];

        self::assertSame(2, VersionSummary::blocks($now, $before));
        self::assertSame(0, VersionSummary::blocks($now, $now));
    }

    private static function stored(DatabaseInterface $db, int $id): array
    {
        $row = $db->select('snapshot')->from('site_versions')->where('id', $id)->run()->fetch();

        return (array) json_decode((string) ( $row['snapshot'] ?? '' ), true);
    }

    private static function state(array $theme, ?array $doc = null): array
    {
        return [
            'layers' => ['theme' => ['delta' => $theme], 'css' => ''],
            'docs' => $doc === null ? [] : ['3' => ['name' => 'Home', 'doc' => $doc]],
        ];
    }

    /** @param array<string, string> $blocks */
    private static function doc(array $blocks): array
    {
        $sections = [];

        foreach ($blocks as $id => $title) {
            $sections[] = ['id' => $id, 'type' => 'hero', 'settings' => ['title' => $title]];
        }

        return ['meta' => ['title' => 'Home'], 'sections' => $sections];
    }
}
