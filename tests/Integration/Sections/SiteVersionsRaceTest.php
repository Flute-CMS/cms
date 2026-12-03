<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Modules\Studio\Revisions\VersionStore;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Race;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Versions written at one moment from separate connections, with retention trimming under them. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SiteVersionsRaceTest extends IntegrationTestCase
{
    private const KEEP = 3;

    private DatabaseInterface $db;

    /** @var array<string, list<array<string, mixed>>> the tables as they were before the test */
    private array $kept = [];

    public function test_checkpoints_written_at_once_all_read_back_whole_after_retention(): void
    {
        $this->own();

        $this->assertRace([
            'a' => [SiteVersion::CHECKPOINT, 'a', 12],
            'b' => [SiteVersion::CHECKPOINT, 'b', 12],
            'c' => [SiteVersion::AUTO, 'c', 12],
        ]);
    }

    public function test_publishes_and_checkpoints_at_once_neither_fails_nor_leaves_a_broken_version(): void
    {
        $this->own();

        $this->assertRace([
            'publish' => [SiteVersion::PUBLISH, 'p', 12],
            'checkpoint' => [SiteVersion::CHECKPOINT, 'k', 12],
            'again' => [SiteVersion::CHECKPOINT, 'q', 12],
            'auto' => [SiteVersion::AUTO, 'a', 12],
        ]);
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->db)) {
                foreach ($this->kept as $table => $rows) {
                    $this->db->delete($table)->run();
                    foreach ($rows as $row) {
                        $this->db->insert($table)->values($row)->run();
                    }
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    /** @param array<string, array{0: string, 1: string, 2: int}> $jobs kind, label, versions */
    private function assertRace(array $jobs): void
    {
        $database = (string) $this->db->query('SELECT DATABASE()')->fetchColumn();
        $out = Race::run(__DIR__ . '/Fixtures/version-race-worker.php', array_map(fn(array $job): array => [
            $database,
            $this->db->getPrefix(),
            $job[0],
            $job[1],
            $job[2],
            self::KEEP,
        ], $jobs));

        self::assertSame(array_fill_keys(array_keys($jobs), 'ok'), $out);

        $store = new VersionStore($this->db);
        $rows = $this->db->select(['id', 'note', 'kind'])->from('site_versions')->fetchAll();
        self::assertNotSame([], $rows);
        foreach ($rows as $row) {
            $state = $store->state((int) $row['id']);
            self::assertNotNull($state, "version {$row['note']} reads back");
            if ($row['kind'] === SiteVersion::PUBLISH) {
                self::assertSame('/*' . $row['note'] . '*/', $state['layers']['css'] ?? null);

                continue;
            }
            self::assertSame(['meta' => ['title' => 'FAQ']], $state['docs'][990_002]['doc'] ?? null, $row['note']);
            self::assertSame(['meta' => ['title' => $row['note']]], $state['docs'][990_001]['doc'] ?? null);
        }
    }

    /** Retention with a small KEEP trims rows it did not make: the test holds the tables for its run. */
    private function own(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $this->db = $app->get(DatabaseInterface::class);
        foreach (['site_versions', 'site_layers'] as $table) {
            $this->kept[$table] = $this->db->select()->from($table)->fetchAll();
        }
        $this->db->delete('site_versions')->run();
    }
}
