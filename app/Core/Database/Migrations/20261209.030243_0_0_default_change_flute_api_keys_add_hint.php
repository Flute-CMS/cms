<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault5b66d06c8655ed5eabaff1a3bcef735e extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('api_keys')
        ->addColumn('hint', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 8, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('api_keys')
        ->dropColumn('hint')
        ->update();
    }
}
