<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use Cycle\Migrations\Capsule;
use Cycle\Migrations\Migration;
use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Modules\Studio\Revisions\VersionStore;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PublishedAtReversalPlacesMigrationTest extends IntegrationTestCase
{
    private DatabaseInterface $db;

    private Migration $migration;

    /** @var array<string, list<int>> table => ids this test made */
    private array $made = [];

    public function test_rolling_back_refuses_a_refund_finer_than_a_hundredth_and_changes_nothing(): void
    {
        $this->boot();
        $invoice = $this->invoice();
        $exact = $this->reversal($invoice, 1000, 3);
        $finer = $this->reversal($invoice, 1001, 3);

        try {
            $this->migration->down();
            self::fail('down() rounded 1.001 KWD into hundredths');
        } catch (RuntimeException $e) {
            self::assertStringContainsString((string) $finer, $e->getMessage());
        }

        self::assertTrue($this->db->table('payment_reversals')->hasColumn('gateway_amount_places'));
        self::assertSame([1000, 3], $this->amount($exact));
    }

    public function test_rolling_back_refuses_a_server_shown_against_a_global_hide(): void
    {
        $this->boot();
        $server = new \Flute\Core\Database\Entities\Server();
        $server->name = 'phpunit-menu';
        $server->ip = '127.0.0.1';
        $server->port = 27_015;
        $server->mod = '730';
        $server->enabled = true;
        $server->createdAt = new DateTimeImmutable();
        $server->saveOrFail();
        $item = 'phpunit-' . bin2hex(random_bytes(4));

        try {
            $this->db->insert('link_menu_overrides')->values(['item_id' => $item, 'hidden' => true])->run();
            $this->db
                ->insert('link_menu_overrides')
                ->values([
                    'item_id' => $item,
                    'server_id' => $server->id,
                    'hidden' => false,
                ])
                ->run();

            try {
                $this->migration->down();
                self::fail('down() turned a shown item into a hidden one');
            } catch (RuntimeException $e) {
                self::assertStringContainsString($item . '@' . $server->id, $e->getMessage());
            }
            self::assertTrue($this->db->table('comments')->hasColumn('published_at'));
        } finally {
            $this->db->delete('link_menu_overrides')->where('item_id', $item)->run();
            $this->db->delete('servers')->where('id', $server->id)->run();
        }
    }

    public function test_down_then_up_keeps_refund_amounts_whole_versions_and_first_publications(): void
    {
        $this->boot();
        $invoice = $this->invoice();
        $yen = $this->reversal($invoice, 103, 0);
        $dinar = $this->reversal($invoice, 1000, 3);
        $legacy = $this->reversal($invoice, 500, null);

        $store = new VersionStore($this->db);
        $faq = ['name' => 'FAQ', 'doc' => ['sections' => [['id' => 'q', 'type' => 'faq']]]];
        $home = static fn(string $title): array => ['name' => 'Home', 'doc' => ['meta' => ['title' => $title]]];
        $this->made['site_versions'][] = $store->record(SiteVersion::CHECKPOINT, [
            'layers' => [],
            'docs' => [990_001 => $home('A'), 990_002 => $faq],
        ]);
        $delta = $store->record(SiteVersion::CHECKPOINT, [
            'layers' => [],
            'docs' => [
                990_001 => $home('B'),
                990_002 => $faq,
            ],
        ]);
        $this->made['site_versions'][] = $delta;
        self::assertArrayHasKey('base', $this->snapshot($delta));

        $published = $this->comment('published');
        $queuedThenEdited = $this->comment('pending', edited: true);
        $approvedThenEdited = $this->comment('pending', edited: true);
        $this->audit('discussion.comment.approved', $approvedThenEdited, null);
        $hidden = $this->comment('hidden');
        $hiddenFromQueue = $this->comment('hidden');
        $this->audit('discussion.comment.hidden', $hiddenFromQueue, '{"type": "x", "never_published": true}');

        $this->migration->down();

        $whole = $this->snapshot($delta);
        self::assertArrayNotHasKey('base', $whole);
        self::assertSame($faq, $whole['docs']['990002'] ?? null, 'the old reader sees every page');

        $this->migration->up();

        self::assertSame([10_300, null], $this->amount($yen), '103 JPY in hundredths');
        self::assertSame([100, null], $this->amount($dinar), '1.000 KWD in hundredths');
        self::assertSame([500, null], $this->amount($legacy));
        self::assertNotNull($this->publishedAt($published));
        self::assertNull($this->publishedAt($queuedThenEdited), 'an edit in the queue is no publication');
        self::assertNotNull($this->publishedAt($approvedThenEdited));
        self::assertNotNull($this->publishedAt($hidden));
        self::assertNull($this->publishedAt($hiddenFromQueue));
        self::assertSame($faq, $store->state($delta)['docs'][990_002] ?? null);
    }

    public function test_comments_are_walked_in_bounded_batches_and_the_last_hiding_still_decides(): void
    {
        $this->boot();
        $batch = (int) ( new \ReflectionClassConstant($this->migration, 'BATCH') )->getValue();
        $hidden = $this->comment('hidden');
        $pending = $this->comment('pending');
        $this->audit('discussion.comment.hidden', $hidden, '{"type": "x", "never_published": false}');
        $this->audit('discussion.comment.approved', $this->comment('published'), null);
        for ($i = 0; $i < $batch; $i++) {
            $this->comment('pending');
        }
        $this->audit('discussion.comment.hidden', $hidden, '{"type": "x", "never_published": true}');
        $this->audit('discussion.comment.approved', $pending, null);

        $this->migration->down();
        $queries = [];
        $driver = $this->db->getDriver(DatabaseInterface::READ);
        self::assertInstanceOf(\Cycle\Database\Driver\Driver::class, $driver);
        $driver->setLogger(new class($queries) extends \Psr\Log\AbstractLogger {
            public function __construct(
                private array &$queries,
            ) {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                if (preg_match('/^SELECT\b.*\bFROM `\w*(comments|audit_logs)`/s', (string) $message, $table) === 1) {
                    $this->queries[] = [$table[1], (string) $message, (int) ( $context['rowCount'] ?? 0 )];
                }
            }
        });
        try {
            $this->migration->up();
        } finally {
            $driver->setLogger(new \Psr\Log\NullLogger());
        }

        $walks = 0;
        foreach ($queries as [$table, $sql, $rows]) {
            self::assertLessThanOrEqual($batch, $rows, $sql);
            if ($table === 'comments') {
                $walks++;
                continue;
            }
            self::assertSame(1, preg_match('/`(?:entity_id|id)`\s*IN\s*\(([^)]*)\)/', $sql, $in), $sql);
            self::assertLessThanOrEqual($batch, substr_count($in[1], '?'), 'audit rows of one batch only');
        }
        self::assertGreaterThan(1, $walks);
        self::assertNull($this->publishedAt($hidden), 'the newest hiding said it was never public');
        self::assertNotNull($this->publishedAt($pending));
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->migration) && !$this->db->table('comments')->hasColumn('published_at')) {
                $this->migration->up();
            }
            foreach (['audit_logs', 'comments', 'site_versions', 'payment_reversals', 'payment_invoices'] as $table) {
                if (( $this->made[$table] ?? [] ) !== []) {
                    $this->db
                        ->delete($table)
                        ->where('id', 'IN', new \Cycle\Database\Injection\Parameter($this->made[$table]))
                        ->run();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function boot(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $this->db = $app->get(DatabaseInterface::class);
        $file = glob(self::projectPath('app/Core/Database/Migrations/20261110.125050_*.php'))[0];
        require_once $file;
        $this->migration = ( new \Migration\OrmDefault9da0fe7fa1c948bb8db28bb00ead0444() )->withCapsule(new Capsule($this->db));
    }

    private function invoice(): int
    {
        $user = (int) $this->db
            ->select('id')
            ->from('users')
            ->orderBy('id')
            ->limit(1)
            ->run()
            ->fetchColumn();
        $id = (int) $this->db
            ->insert('payment_invoices')
            ->values([
                'user_id' => $user,
                'gateway' => 'phpunit',
                'transaction_id' => 'phpunit-places-' . bin2hex(random_bytes(6)),
                'amount' => 10,
                'original_amount' => 10,
                'is_paid' => 1,
                'paid_at' => new DateTimeImmutable(),
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
        $this->made['payment_invoices'][] = $id;

        return $id;
    }

    private function reversal(int $invoice, int $minor, ?int $places): int
    {
        $id = (int) $this->db
            ->insert('payment_reversals')
            ->values([
                'invoice_id' => $invoice,
                'type' => 'refund',
                'event_id' => 'phpunit-' . bin2hex(random_bytes(6)),
                'balance_delta' => 0,
                'gateway_amount_minor' => $minor,
                'gateway_amount_places' => $places,
                'reason' => '',
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
        $this->made['payment_reversals'][] = $id;

        return $id;
    }

    /** @return array{0: ?int, 1: ?int} */
    private function amount(int $id): array
    {
        $row = $this->db
            ->select(['gateway_amount_minor', 'gateway_amount_places'])
            ->from('payment_reversals')
            ->where('id', $id)
            ->run()
            ->fetch();

        return [
            $row['gateway_amount_minor'] === null ? null : (int) $row['gateway_amount_minor'],
            $row['gateway_amount_places'] === null ? null : (int) $row['gateway_amount_places'],
        ];
    }

    private function snapshot(int $id): array
    {
        return (array) json_decode(
            (string) $this->db
                ->select('snapshot')
                ->from('site_versions')
                ->where('id', $id)
                ->run()
                ->fetchColumn(),
            true,
        );
    }

    private function comment(string $status, bool $edited = false): int
    {
        $id = (int) $this->db
            ->insert('comments')
            ->values([
                'subject_type' => 'phpunit',
                'subject_id' => 'migration',
                'body' => 'x',
                'status' => $status,
                'edited_at' => $edited ? new DateTimeImmutable() : null,
                'created_at' => new DateTimeImmutable('-1 day'),
            ])
            ->run();
        $this->made['comments'][] = $id;

        return $id;
    }

    private function audit(string $action, int $comment, ?string $payload): void
    {
        $this->made['audit_logs'][] = (int) $this->db
            ->insert('audit_logs')
            ->values([
                'action' => $action,
                'entity' => 'comment',
                'entity_id' => (string) $comment,
                'payload' => $payload,
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
    }

    private function publishedAt(int $comment): mixed
    {
        return $this->db
            ->select('published_at')
            ->from('comments')
            ->where('id', $comment)
            ->run()
            ->fetchColumn();
    }
}
