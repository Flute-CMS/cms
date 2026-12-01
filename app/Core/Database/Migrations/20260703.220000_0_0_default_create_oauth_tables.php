<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreateOauthTables extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('oauth_clients')) {
            $this->table('oauth_clients')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('client_id', 'string', ['nullable' => false, 'size' => 80])
                ->addColumn('secret', 'string', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('name', 'string', ['nullable' => false, 'size' => 255])
                ->addColumn('redirect_uris', 'json', ['nullable' => false])
                ->addColumn('scopes', 'json', ['nullable' => false])
                ->addColumn('grants', 'json', ['nullable' => false])
                ->addColumn('confidential', 'boolean', ['nullable' => false, 'defaultValue' => true])
                ->addColumn('user_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['client_id'], ['name' => 'idx_oauth_clients_client_id', 'unique' => true])
                ->addForeignKey(['user_id'], 'users', ['id'], [
                    'name' => 'fk_oauth_clients_user',
                    'delete' => 'SET NULL',
                    'update' => 'CASCADE',
                    'indexCreate' => false,
                ])
                ->setPrimaryKeys(['id'])
                ->create();
        }

        if (!$this->database()->hasTable('oauth_auth_codes')) {
            $this->table('oauth_auth_codes')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('code', 'string', ['nullable' => false, 'size' => 64])
                ->addColumn('client_id', 'string', ['nullable' => false, 'size' => 80])
                ->addColumn('user_id', 'integer', ['nullable' => false])
                ->addColumn('redirect_uri', 'string', ['nullable' => false, 'size' => 255])
                ->addColumn('scopes', 'json', ['nullable' => false])
                ->addColumn('code_challenge', 'string', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('code_challenge_method', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 10])
                ->addColumn('expires_at', 'datetime', ['nullable' => false])
                ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['code'], ['name' => 'idx_oauth_auth_codes_code', 'unique' => true])
                ->addIndex(['client_id'], ['name' => 'idx_oauth_auth_codes_client', 'unique' => false])
                ->addForeignKey(['user_id'], 'users', ['id'], [
                    'name' => 'fk_oauth_auth_codes_user',
                    'delete' => 'CASCADE',
                    'update' => 'CASCADE',
                    'indexCreate' => false,
                ])
                ->setPrimaryKeys(['id'])
                ->create();
        }

        $pat = $this->table('personal_access_tokens');
        if ($this->database()->hasTable('personal_access_tokens')
            && !$this->database()->table('personal_access_tokens')->getSchema()->hasColumn('client_id')) {
            $pat->addColumn('client_id', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 80])
                ->update();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('oauth_auth_codes')) {
            $this->table('oauth_auth_codes')->drop();
        }

        if ($this->database()->hasTable('oauth_clients')) {
            $this->table('oauth_clients')->drop();
        }

        if ($this->database()->hasTable('personal_access_tokens')
            && $this->database()->table('personal_access_tokens')->getSchema()->hasColumn('client_id')) {
            $this->table('personal_access_tokens')->dropColumn('client_id')->update();
        }
    }
}
