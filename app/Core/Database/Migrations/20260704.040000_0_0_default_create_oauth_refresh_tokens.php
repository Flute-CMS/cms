<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreateOauthRefreshTokens extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('oauth_refresh_tokens')) {
            $this->table('oauth_refresh_tokens')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('token', 'string', ['nullable' => false, 'size' => 64])
                ->addColumn('client_id', 'string', ['nullable' => false, 'size' => 80])
                ->addColumn('user_id', 'integer', ['nullable' => false])
                ->addColumn('access_token_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('scopes', 'json', ['nullable' => false])
                ->addColumn('expires_at', 'datetime', ['nullable' => false])
                ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['token'], ['name' => 'idx_oauth_refresh_token', 'unique' => true])
                ->addIndex(['client_id'], ['name' => 'idx_oauth_refresh_client', 'unique' => false])
                ->addForeignKey(['user_id'], 'users', ['id'], [
                    'name' => 'fk_oauth_refresh_user',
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
        if ($this->database()->hasTable('oauth_refresh_tokens')) {
            $this->table('oauth_refresh_tokens')->drop();
        }
    }
}
