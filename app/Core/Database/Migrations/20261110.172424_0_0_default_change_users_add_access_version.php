<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultF513853c721a07f7c521a8aab833267a extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('users')
        ->addColumn('access_version', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('users')
        ->dropColumn('access_version')
        ->update();
    }
}
