<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault52f5eacdec078f4c9a7c465a14785770 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('api_keys')
            ->addColumn('scopes', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->update();
    }

    public function down(): void
    {
        $this->table('api_keys')
            ->dropColumn('scopes')
            ->update();
    }
}
