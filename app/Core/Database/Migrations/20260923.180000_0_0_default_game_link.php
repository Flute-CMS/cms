<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultGameLink extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('servers')
            ->addColumn('last_seen_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->update();

        $this->table('command_deliveries')
            ->addColumn('kind', 'string', ['nullable' => false, 'defaultValue' => 'raw', 'size' => 16])
            ->addColumn('payload', 'json', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('identity_type', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32])
            ->addColumn('identity_value', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64])
            ->addColumn('player_name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64])
            ->addColumn('require_online', 'boolean', ['nullable' => false, 'defaultValue' => false])
            ->addColumn('not_before', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('expires_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->update();

        $this->table('link_codes')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('code', 'string', ['nullable' => false, 'size' => 16])
            ->addColumn('user_id', 'integer', ['nullable' => false])
            ->addColumn('expires_at', 'datetime', ['nullable' => false])
            ->addColumn('used_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['code'], ['name' => 'flute_link_codes_index_code_6ab2e4679d231', 'unique' => true])
            ->addIndex(['user_id'], ['name' => 'flute_link_codes_index_user_id_6ab2e4679d235', 'unique' => false])
            ->addForeignKey(['user_id'], 'users', ['id'], [
                'name' => 'fk_link_codes_user',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('link_codes')->drop();

        $this->table('command_deliveries')
            ->dropColumn('kind')
            ->dropColumn('payload')
            ->dropColumn('identity_type')
            ->dropColumn('identity_value')
            ->dropColumn('player_name')
            ->dropColumn('require_online')
            ->dropColumn('not_before')
            ->dropColumn('expires_at')
            ->update();

        $this->table('servers')->dropColumn('last_seen_at')->update();
    }
}
