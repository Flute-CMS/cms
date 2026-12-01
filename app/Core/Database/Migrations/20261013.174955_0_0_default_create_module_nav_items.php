<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateModuleNavItems extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('module_nav_items')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('module', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 100, 'comment' => ''])
        ->addColumn('item_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['module'], ['name' => 'flute_module_nav_items_index_module_6ace6f42e9a4a', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('module_nav_items')->drop();
    }
}
