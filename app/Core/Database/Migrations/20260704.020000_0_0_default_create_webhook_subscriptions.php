<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreateWebhookSubscriptions extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('webhook_subscriptions')) {
            $this->table('webhook_subscriptions')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('url', 'string', ['nullable' => false, 'size' => 500])
                ->addColumn('events', 'json', ['nullable' => false])
                ->addColumn('secret', 'string', ['nullable' => false, 'size' => 255])
                ->addColumn('active', 'boolean', ['nullable' => false, 'defaultValue' => true])
                ->addColumn('user_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('failure_count', 'integer', ['nullable' => false, 'defaultValue' => 0])
                ->addColumn('last_status', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('last_error', 'string', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['user_id'], ['name' => 'idx_webhook_subs_user', 'unique' => false])
                ->addForeignKey(['user_id'], 'users', ['id'], [
                    'name' => 'fk_webhook_subs_user',
                    'delete' => 'CASCADE',
                    'update' => 'CASCADE',
                    'indexCreate' => false,
                ])
                ->setPrimaryKeys(['id'])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('webhook_subscriptions')) {
            $this->table('webhook_subscriptions')->drop();
        }
    }
}
