<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultChangeCommandDeliveriesAddDedupeKey extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        // Existing rows get NULL, and NULLs never collide in a unique index.
        $this->table('command_deliveries')
        ->addColumn('dedupe_key', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 96, 'comment' => ''])
        ->addIndex(['source_module', 'status', 'created_at'], ['name' => '838a2cd71cd4396cad8877118b6ffbb4', 'unique' => false])
        ->addIndex(['server_id', 'source_module', 'dedupe_key'], [
            'name' => '77a439b3e047b03d01148e1c7b235b3e',
            'unique' => true,
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('command_deliveries')
        ->dropIndex(['source_module', 'status', 'created_at'])
        ->dropIndex(['server_id', 'source_module', 'dedupe_key'])
        ->dropColumn('dedupe_key')
        ->update();
    }
}
