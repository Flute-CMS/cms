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

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PrivacyAccountTablesIntegrationTest extends IntegrationTestCase
{
    private const GATEWAY = 'phpunit.pii.acct';

    private const OWNED = [
        'personal_access_tokens',
        'oauth_auth_codes',
        'oauth_refresh_tokens',
        'link_codes',
        'user_cosmetics',
        'announcement_dismissals',
    ];

    private DatabaseInterface $db;

    private int $erased;

    private int $other;

    private string $client;

    private int $invoice;

    private DateTimeImmutable $now;

    /** @var array<string, list<int>> */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $this->db = $app->get(DatabaseInterface::class);
        $this->now = new DateTimeImmutable();
        $this->erased = $this->user();
        $this->other = $this->user();
        $this->client = 'phpunit_' . bin2hex(random_bytes(6));
        $this->insert('oauth_clients', [
            'client_id' => $this->client,
            'name' => 'PHPUnit app',
            'redirect_uris' => '[]',
            'scopes' => '[]',
            'grants' => '[]',
            'user_id' => $this->erased,
        ]);
        $this->invoice = $this->insert('payment_invoices', [
            'gateway' => self::GATEWAY,
            'transaction_id' => 'pii_' . bin2hex(random_bytes(5)),
            'amount' => 10,
            'original_amount' => 10,
            'is_paid' => 1,
            'user_id' => $this->erased,
            'created_at' => $this->now,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->made) as $table => $ids) {
            $this->db
                ->delete($table)
                ->where('id', 'IN', new \Cycle\Database\Injection\Parameter($ids))
                ->run();
        }
        foreach ([$this->erased, $this->other] as $id) {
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

    public function test_erasure_leaves_no_personal_row_and_keeps_shared_ones_without_the_author(): void
    {
        $this->seedOwned($this->erased);
        $this->seedOwned($this->other);
        $chargeback = $this->insert('payment_chargebacks', [
            'amount' => 10,
            'reason' => 'fraud',
            'user_id' => $this->erased,
            'invoice_id' => $this->invoice,
            'resolvedBy_id' => $this->erased,
        ]);
        $reversal = $this->insert('payment_reversals', [
            'type' => 'refund',
            'event_id' => 'pii_' . bin2hex(random_bytes(5)),
            'invoice_id' => $this->invoice,
            'actor_id' => $this->erased,
        ]);
        $hook = $this->insert('webhook_subscriptions', [
            'url' => 'https://example.test/hook',
            'events' => '["*"]',
            'secret' => 'x',
            'user_id' => $this->erased,
        ]);
        $version = $this->insert('site_versions', ['snapshot' => '{}', 'user_id' => $this->erased]);
        $comment = $this->insert('studio_comments', [
            'page' => '/',
            'body' => 'move this up',
            'author_id' => $this->erased,
            'resolved_by' => $this->erased,
        ]);
        $broadcast = $this->insert('notification_broadcasts', [
            'audience' => '{}',
            'channels' => '[]',
            'title' => 'Wipe',
            'content' => 'Friday',
            'scheduled_at' => $this->now,
            'author_id' => $this->erased,
        ]);

        app(EraseUserDataJob::class)->handle(['user_id' => $this->erased, 'confirmed' => true, 'token' => 'tok']);

        foreach (self::OWNED as $table) {
            self::assertSame(0, $this->rowsOf($table, $this->erased), $table);
            self::assertSame(1, $this->rowsOf($table, $this->other), $table . ' of someone else');
        }
        self::assertSame(
            [$this->erased, null],
            $this->pick('payment_chargebacks', $chargeback, 'user_id', 'resolvedBy_id'),
        );
        self::assertSame([null], $this->pick('payment_reversals', $reversal, 'actor_id'));
        self::assertSame([null], $this->pick('webhook_subscriptions', $hook, 'user_id'));
        self::assertSame([null], $this->pick('site_versions', $version, 'user_id'));
        self::assertSame(
            [null, null, 'move this up'],
            $this->pick('studio_comments', $comment, 'author_id', 'resolved_by', 'body'),
        );
        self::assertSame([null], $this->pick('notification_broadcasts', $broadcast, 'author_id'));
        self::assertSame(
            [null, 'PHPUnit app'],
            array_values(
                $this->db
                    ->select(['user_id', 'name'])
                    ->from('oauth_clients')
                    ->where('client_id', $this->client)
                    ->fetchAll()[0],
            ),
        );
    }

    public function test_export_hands_over_the_account_tables_without_secrets(): void
    {
        $this->seedOwned($this->erased);
        $this->seedOwned($this->other);
        $this->insert('payment_chargebacks', [
            'amount' => 10,
            'reason' => 'fraud',
            'user_id' => $this->erased,
            'invoice_id' => $this->invoice,
        ]);
        $this->insert('studio_comments', ['page' => '/', 'body' => 'my note', 'author_id' => $this->erased]);
        $this->insert('studio_comments', ['page' => '/', 'body' => 'not mine', 'author_id' => $this->other]);

        $token = 'tok' . bin2hex(random_bytes(6));
        $path = GdprPaths::exportFile($this->erased, $token);

        try {
            app(ExportUserDataJob::class)->handle(['user_id' => $this->erased, 'token' => $token]);
            $data = json_decode((string) file_get_contents($path), true)['data'];
        } finally {
            @unlink($path);
        }

        self::assertSame(['CLI token'], array_column($data['api_tokens'], 'name'));
        self::assertArrayNotHasKey('token', $data['api_tokens'][0]);
        self::assertSame(['minecraft'], array_column($data['game_link_codes'], 'identity_type'));
        self::assertArrayNotHasKey('code', $data['game_link_codes'][0]);
        self::assertSame(['frame'], array_column($data['cosmetics'], 'kind'));
        self::assertSame(['fraud'], array_column($data['chargebacks'], 'reason'));
        self::assertSame(['my note'], array_column($data['studio_comments'], 'body'));
    }

    private function seedOwned(int $userId): void
    {
        $this->insert('personal_access_tokens', [
            'user_id' => $userId,
            'name' => 'CLI token',
            'token' => bin2hex(random_bytes(32)),
            'abilities' => '["*"]',
            'created_ip' => '203.0.113.7',
        ]);
        $this->insert('oauth_auth_codes', [
            'code' => bin2hex(random_bytes(32)),
            'client_id' => $this->client,
            'user_id' => $userId,
            'redirect_uri' => 'https://example.test/cb',
            'scopes' => '[]',
            'expires_at' => $this->now,
            'created_at' => $this->now,
        ]);
        $this->insert('oauth_refresh_tokens', [
            'token' => bin2hex(random_bytes(32)),
            'client_id' => $this->client,
            'user_id' => $userId,
            'scopes' => '[]',
            'expires_at' => $this->now,
            'created_at' => $this->now,
        ]);
        $this->insert('link_codes', [
            'code' => strtoupper(bin2hex(random_bytes(4))),
            'user_id' => $userId,
            'expires_at' => $this->now,
            'created_at' => $this->now,
            'identity_type' => 'minecraft',
            'identity_value' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        ]);
        $this->insert('user_cosmetics', ['kind' => 'frame', 'item_id' => 1, 'user_id' => $userId]);
        $this->insert('announcement_dismissals', [
            'announcement_id' => 1,
            'user_id' => $userId,
            'hash' => 'h',
            'created_at' => $this->now,
        ]);
    }

    private function rowsOf(string $table, int $userId): int
    {
        return $this->db->select()->from($table)->where('user_id', $userId)->count();
    }

    /** @return list<mixed> */
    private function pick(string $table, int $id, string ...$columns): array
    {
        $row = $this->db->select($columns)->from($table)->where('id', $id)->fetchAll()[0];

        return array_map(static fn(mixed $value): mixed => is_numeric($value)
            && (string) (int) $value === (string) $value
                ? (int) $value
                : $value, array_values($row));
    }

    /** @param array<string, mixed> $values */
    private function insert(string $table, array $values): int
    {
        $id = (int) $this->db->insert($table)->values($values)->run();
        $this->made[$table][] = $id;

        return $id;
    }

    private function user(): int
    {
        $user = new User();
        $user->name = 'PHPUnit PII Account';
        $user->email = 'phpunit_pii_acct_' . bin2hex(random_bytes(8)) . '@example.test';
        $user->login = $user->email;
        $user->save();

        return (int) User::query()->where('email', $user->email)->fetchOne()->id;
    }
}
