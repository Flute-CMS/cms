<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\DatabaseManager;
use Flute\Core\Database\Entities\Bucket;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DatabaseContractIntegrationTest extends IntegrationTestCase
{
    public function test_real_database_contains_required_core_tables_and_columns(): void
    {
        $database = $this->bootApp()->get(DatabaseManager::class)->database();

        foreach ($this->requiredSchema() as $table => $columns) {
            self::assertTrue($database->hasTable($table), "Table {$table} is missing.");

            $dbTable = $database->table($table);
            foreach ($columns as $column) {
                self::assertTrue($dbTable->hasColumn($column), "Column {$table}.{$column} is missing.");
            }
        }
    }

    public function test_active_record_write_read_update_delete_flow_uses_real_database(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $id = 'phpunit_bucket_' . bin2hex(random_bytes(8));
        $this->deleteBucket($id);

        try {
            $bucket = (new Bucket())
                ->setId($id)
                ->setTokens(3)
                ->setReplenishedAt(time())
                ->setExpiresAt(time() + 60);
            $bucket->save();

            $created = Bucket::query()->where('id', $id)->fetchOne();
            self::assertInstanceOf(Bucket::class, $created);
            self::assertSame(3, $created->getTokens());

            $created->setTokens(1);
            $created->save();

            $updated = Bucket::query()->where('id', $id)->fetchOne();
            self::assertInstanceOf(Bucket::class, $updated);
            self::assertSame(1, $updated->getTokens());

            $updated->delete();

            self::assertNull(Bucket::query()->where('id', $id)->fetchOne());
        } finally {
            $this->deleteBucket($id);
        }
    }

    /**
     * @return array<string,list<string>>
     */
    private function requiredSchema(): array
    {
        return [
            'users' => ['id', 'email', 'password', 'balance', 'created_at', 'updated_at'],
            'roles' => ['id', 'name', 'priority', 'created_at', 'updated_at'],
            'permissions' => ['id', 'name', 'desc', 'created_at', 'updated_at'],
            'pages' => ['id', 'route', 'title', 'created_at', 'updated_at'],
            'page_blocks' => ['id', 'page_id', 'widget', 'gridstack', 'settings'],
            'modules' => ['id', 'key', 'status'],
            'themes' => ['id', 'key', 'status', 'created_at', 'updated_at'],
            'currencies' => ['id', 'code', 'minimum_value', 'exchange_rate', 'auto_rate'],
            'payment_gateways' => ['id', 'name', 'adapter', 'enabled', 'additional'],
            'payment_invoices' => ['id', 'gateway', 'transaction_id', 'amount', 'is_paid', 'user_id'],
            'balance_histories' => ['id', 'user_id', 'type', 'amount', 'balance_after', 'source', 'created_at'],
            'audit_logs' => ['id', 'actor_id', 'action', 'entity', 'entity_id', 'payload', 'ip', 'created_at'],
            'remember_tokens' => ['id', 'user_id', 'userDevice_id', 'token', 'mfa_passed', 'last_used_at'],
            'notifications' => ['id', 'user_id', 'type', 'title', 'content', 'viewed', 'created_at'],
            'notification_templates' => ['id', 'key', 'module', 'title', 'content', 'is_enabled'],
            'buckets' => ['id', 'tokens', 'replenished_at', 'expires_at'],
        ];
    }

    private function deleteBucket(string $id): void
    {
        $bucket = Bucket::query()->where('id', $id)->fetchOne();
        if ($bucket instanceof Bucket) {
            $bucket->delete();
        }
    }
}
