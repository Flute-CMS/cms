<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreatePersonalAccessTokens extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('personal_access_tokens')) {
            $this->table('personal_access_tokens')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('user_id', 'integer', ['nullable' => false])
                ->addColumn('name', 'string', ['nullable' => false, 'size' => 255])
                ->addColumn('token', 'string', ['nullable' => false, 'size' => 64])
                ->addColumn('abilities', 'json', ['nullable' => false])
                ->addColumn('last_used_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('expires_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('created_ip', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 45])
                ->addColumn('last_used_ip', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 45])
                ->addColumn('user_agent', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255])
                ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['user_id'], ['name' => 'idx_personal_access_tokens_user', 'unique' => false])
                ->addIndex(['token'], ['name' => 'idx_personal_access_tokens_token', 'unique' => true])
                ->addForeignKey(['user_id'], 'users', ['id'], [
                    'name' => 'fk_personal_access_tokens_user',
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
        if ($this->database()->hasTable('personal_access_tokens')) {
            $this->table('personal_access_tokens')->drop();
        }
    }
}
