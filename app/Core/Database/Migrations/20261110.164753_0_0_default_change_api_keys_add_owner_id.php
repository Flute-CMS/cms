<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault6f4a9618756475ff25e2e4b03910eb90 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('api_keys')
        ->addColumn('owner_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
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
        $this->table('api_keys')
        ->dropColumn('owner_id')
        ->update();
    }
}
