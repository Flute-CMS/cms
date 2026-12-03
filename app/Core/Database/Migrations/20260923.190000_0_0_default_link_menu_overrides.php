<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultLinkMenuOverrides extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('link_menu_overrides')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('item_id', 'string', ['nullable' => false, 'size' => 128])
            ->addColumn('server_id', 'integer', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('position', 'integer', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('hidden', 'boolean', ['nullable' => false, 'defaultValue' => false])
            ->addColumn('hidden_until', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('labels', 'json', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addIndex(['item_id', 'server_id'], ['name' => 'flute_link_menu_overrides_item_server', 'unique' => true])
            ->addForeignKey(['server_id'], 'servers', ['id'], [
                'name' => 'fk_link_menu_overrides_server',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('link_menu_overrides')->drop();
    }
}
