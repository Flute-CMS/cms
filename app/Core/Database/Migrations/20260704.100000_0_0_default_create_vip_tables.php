<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreateVipTables extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('vip_grants')) {
            $this->table('vip_grants')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('player_id', 'integer', ['nullable' => false])
                ->addColumn('user_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('server_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('group', 'string', ['nullable' => false, 'size' => 64])
                ->addColumn('source', 'string', ['nullable' => false, 'size' => 16, 'defaultValue' => 'manual'])
                ->addColumn('status', 'string', ['nullable' => false, 'size' => 16, 'defaultValue' => 'active'])
                ->addColumn('expires_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('granted_by_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('created_at', 'datetime', ['nullable' => false])
                ->addIndex(['player_id', 'status'], ['name' => 'idx_vip_grants_player_status', 'unique' => false])
                ->addIndex(['server_id', 'status', 'expires_at'], ['name' => 'idx_vip_grants_server_status_expires', 'unique' => false])
                ->addIndex(['source'], ['name' => 'idx_vip_grants_source', 'unique' => false])
                ->setPrimaryKeys(['id'])
                ->create();
        }

        if (!$this->database()->hasTable('vip_groups')) {
            $this->table('vip_groups')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('server_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('name', 'string', ['nullable' => false, 'size' => 64])
                ->addColumn('title', 'string', ['nullable' => false, 'size' => 128])
                ->addColumn('role_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('sort', 'integer', ['nullable' => false, 'defaultValue' => 0])
                ->addIndex(['server_id'], ['name' => 'idx_vip_groups_server', 'unique' => false])
                ->addIndex(['name'], ['name' => 'idx_vip_groups_name', 'unique' => false])
                ->setPrimaryKeys(['id'])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('vip_groups')) {
            $this->table('vip_groups')->drop();
        }
        if ($this->database()->hasTable('vip_grants')) {
            $this->table('vip_grants')->drop();
        }
    }
}
