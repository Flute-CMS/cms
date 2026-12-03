<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreateServerGroups extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('server_groups')) {
            $this->table('server_groups')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('name', 'string', ['nullable' => false, 'size' => 255])
                ->addColumn('slug', 'string', ['nullable' => false, 'size' => 255])
                ->addColumn('color', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32])
                ->addColumn('description', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255])
                ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP'])
                ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addIndex(['slug'], ['name' => 'idx_server_groups_slug', 'unique' => true])
                ->setPrimaryKeys(['id'])
                ->create();
        }

        if (!$this->database()->hasTable('server_group_members')) {
            $this->table('server_group_members')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('server_group_id', 'integer', ['nullable' => false])
                ->addColumn('server_id', 'integer', ['nullable' => false])
                ->addIndex(['server_group_id', 'server_id'], ['name' => 'idx_server_group_members_uniq', 'unique' => true])
                ->addIndex(['server_id'], ['name' => 'idx_server_group_members_server', 'unique' => false])
                ->addForeignKey(['server_group_id'], 'server_groups', ['id'], [
                    'name' => 'fk_server_group_members_group',
                    'delete' => 'CASCADE',
                    'update' => 'CASCADE',
                    'indexCreate' => false,
                ])
                ->addForeignKey(['server_id'], 'servers', ['id'], [
                    'name' => 'fk_server_group_members_server',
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
        if ($this->database()->hasTable('server_group_members')) {
            $this->table('server_group_members')->drop();
        }
        if ($this->database()->hasTable('server_groups')) {
            $this->table('server_groups')->drop();
        }
    }
}
