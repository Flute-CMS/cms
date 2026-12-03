<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultDc0ca69c72ba47359a5304bab29efbef extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('servers')
        ->addColumn('proxies', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('servers')
        ->dropColumn('proxies')
        ->update();
    }
}
