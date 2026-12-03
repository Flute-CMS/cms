<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Jobs\EraseUserDataJob;
use Flute\Core\Privacy\Jobs\ExportUserDataJob;
use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * What an erased account leaves in the core tables (discussion, moderation, payments, messaging) and what the export hands over.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PrivacyCoreTablesIntegrationTest extends IntegrationTestCase
{
    private const TYPE = 'phpunit.pii';

    private DatabaseInterface $db;

    private int $erased;

    private int $other;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $this->db = $app->get(DatabaseInterface::class);
        $this->now = new DateTimeImmutable();
        $this->erased = $this->user();
        $this->other = $this->user();
    }

    protected function tearDown(): void
    {
        $ids = [$this->erased, $this->other];
        foreach ([
            'comments' => 'subject_type',
            'reactions' => 'subject_type',
            'content_reports' => 'subject_type',
            'staff_notes' => 'subject_key',
            'inbox_claims' => 'source',
            'payment_webhook_events' => 'gateway',
            'payment_invoices' => 'gateway',
        ] as $table => $column) {
            $this->db->delete($table)->where($column, self::TYPE)->run();
        }
        foreach ($ids as $id) {
            foreach ([
                'user_write_restrictions',
                'telegram_chats',
                'balance_purchases',
                'balance_histories',
            ] as $table) {
                $this->db->delete($table)->where('user_id', $id)->run();
            }
            $this->db->update('audit_logs', ['actor_id' => null])->where('actor_id', $id)->run();
            $this->db
                ->delete('audit_logs')
                ->where('entity', 'user')
                ->where('entity_id', (string) $id)
                ->run();
            $this->db->delete('users')->where('id', $id)->run();
        }

        parent::tearDown();
    }

    public function test_discussion_keeps_the_thread_and_forgets_who_wrote_it(): void
    {
        $root = $this->insert('comments', $this->comment($this->erased, 'my words'));
        $reply = $this->insert('comments', $this->comment($this->other, 'an answer') + ['parent_id' => $root]);
        $this->insert('reactions', $this->reaction($this->erased));
        $this->insert('reactions', $this->reaction($this->other));

        $this->erase();

        self::assertSame(
            [[null, 'my words'], [$this->other, 'an answer']],
            array_map(
                static fn(array $row): array => [
                    $row['user_id'] === null ? null : (int) $row['user_id'],
                    $row['body'],
                ],
                $this->db
                    ->select(['user_id', 'body'])
                    ->from('comments')
                    ->where(
                        'id',
                        'IN',
                        new \Cycle\Database\Injection\Parameter([
                            $root,
                            $reply,
                        ]),
                    )
                    ->orderBy('id')
                    ->fetchAll(),
            ),
        );
        self::assertSame(
            [$this->other],
            array_map(
                intval(...),
                array_column(
                    $this->db->select('user_id')->from('reactions')->where('subject_type', self::TYPE)->fetchAll(),
                    'user_id',
                ),
            ),
        );
    }

    public function test_moderation_records_about_others_stay_without_the_erased_account(): void
    {
        $filed = $this->insert('content_reports', $this->report($this->erased, $this->other, 'r1'));
        $about = $this->insert(
            'content_reports',
            $this->report($this->other, $this->erased, 'r2')
            + [
                'resolved_by' => $this->erased,
            ],
        );
        $note = $this->insert('staff_notes', [
            'subject_type' => 'item',
            'subject_key' => self::TYPE,
            'author_user_id' => $this->erased,
            'text' => 'watch this player',
            'created_at' => $this->now,
        ]);
        $own = $this->insert('user_write_restrictions', $this->restriction($this->erased, $this->other));
        $issued = $this->insert(
            'user_write_restrictions',
            $this->restriction($this->other, $this->erased)
            + [
                'lifted_by' => $this->erased,
            ],
        );
        $this->insert('inbox_claims', [
            'source' => self::TYPE,
            'item_id' => '1',
            'user_id' => $this->erased,
            'claimed_at' => $this->now,
            'touched_at' => $this->now,
        ]);

        $this->erase();

        $filedRow = $this->row('content_reports', $filed);
        self::assertSame([$this->erased, 'looks like spam'], [(int) $filedRow['reporter_id'], $filedRow['comment']]);
        $aboutRow = $this->row('content_reports', $about);
        self::assertSame([null, null, 'copied text'], [
            $aboutRow['subject_owner_id'],
            $aboutRow['resolved_by'],
            $aboutRow['subject_preview'],
        ]);
        self::assertSame('watch this player', $this->row('staff_notes', $note)['text']);
        self::assertNull($this->row('user_write_restrictions', $own));
        $issuedRow = $this->row('user_write_restrictions', $issued);
        self::assertSame([$this->other, null, null], [
            (int) $issuedRow['user_id'],
            $issuedRow['created_by'],
            $issuedRow['lifted_by'],
        ]);
        self::assertCount(0, $this->db->select()->from('inbox_claims')->where('source', self::TYPE));
        self::assertSame('deleted_user_' . $this->erased, $this->row('users', $this->erased)['name']);
    }

    public function test_money_rows_stay_and_contact_and_review_links_go(): void
    {
        $tx = 'pii_' . bin2hex(random_bytes(5));
        $purchase = $this->purchase($this->erased, $tx);
        $event = $this->insert('payment_webhook_events', [
            'gateway' => self::TYPE,
            'origin' => 'webhook',
            'state' => 'processed',
            'transaction_id' => $tx,
            'ip' => '203.0.113.9',
            'headers' => '{"x":"y"}',
            'body' => '{"payer_email":"pii@example.test"}',
            'received_at' => $this->now,
        ]);
        $foreign = $this->insert('payment_webhook_events', [
            'gateway' => self::TYPE,
            'origin' => 'webhook',
            'state' => 'processed',
            'transaction_id' => 'someone_else',
            'body' => '{"kept":true}',
            'received_at' => $this->now,
        ]);
        $this->insert('telegram_chats', [
            'user_id' => $this->erased,
            'chat_id' => (string) random_int(100000, 999999999),
            'username' => 'pii_name',
            'created_at' => $this->now,
        ]);
        $this->erase();

        self::assertSame($this->erased, (int) $this->row('balance_purchases', $purchase)['user_id']);
        $scrubbed = $this->row('payment_webhook_events', $event);
        self::assertSame([null, null, null, $tx], [
            $scrubbed['body'],
            $scrubbed['headers'],
            $scrubbed['ip'],
            $scrubbed['transaction_id'],
        ]);
        self::assertSame('{"kept":true}', $this->row('payment_webhook_events', $foreign)['body']);
        self::assertCount(0, $this->db->select()->from('telegram_chats')->where('user_id', $this->erased));
    }

    public function test_export_hands_over_own_activity_and_nobody_elses(): void
    {
        $this->insert('comments', $this->comment($this->erased, 'my words'));
        $this->insert('comments', $this->comment($this->other, 'not mine'));
        $this->insert('reactions', $this->reaction($this->erased));
        $this->insert('content_reports', $this->report($this->erased, $this->other, 'r1'));
        $this->insert('content_reports', $this->report($this->other, $this->erased, 'r2'));
        $this->insert('user_write_restrictions', $this->restriction($this->erased, $this->other));
        $this->insert('telegram_chats', [
            'user_id' => $this->erased,
            'chat_id' => '4242',
            'created_at' => $this->now,
        ]);
        $this->purchase($this->erased, 'pii_' . bin2hex(random_bytes(5)));

        $token = 'tok' . bin2hex(random_bytes(6));
        $path = GdprPaths::exportFile($this->erased, $token);

        try {
            app(ExportUserDataJob::class)->handle(['user_id' => $this->erased, 'token' => $token]);
            $archive = json_decode((string) file_get_contents($path), true);
            $data = $archive['data'];
        } finally {
            @unlink($path);
        }

        self::assertSame(['my words'], array_column($data['comments'], 'body'));
        self::assertSame(['like'], array_column($data['reactions'], 'key'));
        self::assertSame(['r1'], array_column($data['reports_filed'], 'subject_id'));
        self::assertSame(['flood'], array_column($data['write_restrictions'], 'reason'));
        self::assertArrayNotHasKey('created_by', $data['write_restrictions'][0]);
        self::assertSame(['4242'], array_column($data['telegram'], 'chat_id'));
        self::assertSame([5.0], array_map(floatval(...), array_column($data['purchases'], 'amount')));
        self::assertNotEmpty($data['payments']);
    }

    private function erase(): void
    {
        app(EraseUserDataJob::class)->handle(['user_id' => $this->erased, 'confirmed' => true, 'token' => 'tok']);
    }

    private function user(): int
    {
        $user = new User();
        $user->name = 'PHPUnit PII';
        $user->email = 'phpunit_pii_' . bin2hex(random_bytes(8)) . '@example.test';
        $user->login = $user->email;
        $user->verified = true;
        $user->save();

        return (int) User::query()->where('email', $user->email)->fetchOne()->id;
    }

    /** @param array<string, mixed> $values */
    private function insert(string $table, array $values): int
    {
        return (int) $this->db->insert($table)->values($values)->run();
    }

    /** @return array<string, mixed>|null */
    private function row(string $table, int $id): ?array
    {
        return $this->db->select()->from($table)->where('id', $id)->fetchAll()[0] ?? null;
    }

    /** @return array<string, mixed> */
    private function comment(int $userId, string $body): array
    {
        return [
            'subject_type' => self::TYPE,
            'subject_id' => '1',
            'user_id' => $userId,
            'body' => $body,
            'created_at' => $this->now,
        ];
    }

    /** @return array<string, mixed> */
    private function reaction(int $userId): array
    {
        return [
            'subject_type' => self::TYPE,
            'subject_id' => '1',
            'user_id' => $userId,
            'key' => 'like',
            'created_at' => $this->now,
        ];
    }

    /** @return array<string, mixed> */
    private function report(int $reporter, int $owner, string $subjectId): array
    {
        return [
            'reporter_id' => $reporter,
            'subject_type' => self::TYPE,
            'subject_id' => $subjectId,
            'subject_owner_id' => $owner,
            'subject_preview' => 'copied text',
            'reason_code' => 'spam',
            'comment' => 'looks like spam',
            'created_at' => $this->now,
        ];
    }

    /** @return array<string, mixed> */
    private function restriction(int $userId, int $by): array
    {
        return [
            'user_id' => $userId,
            'scope' => '*',
            'reason' => 'flood',
            'created_by' => $by,
            'created_at' => $this->now,
        ];
    }

    private function purchase(int $userId, string $tx): int
    {
        $this->insert('payment_invoices', [
            'gateway' => self::TYPE,
            'transaction_id' => $tx,
            'amount' => 10,
            'original_amount' => 10,
            'is_paid' => 1,
            'user_id' => $userId,
            'created_at' => $this->now,
        ]);
        $ledger = $this->insert('balance_histories', [
            'type' => 'debit',
            'amount' => 5,
            'balance_after' => 0,
            'user_id' => $userId,
            'created_at' => $this->now,
        ]);

        return $this->insert('balance_purchases', [
            'source' => self::TYPE,
            'reference' => $tx,
            'amount' => 5,
            'ledger_id' => $ledger,
            'user_id' => $userId,
            'created_at' => $this->now,
        ]);
    }
}
