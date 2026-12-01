<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultServersAddConnectKeyId extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('servers')
        ->addColumn('connect_key_id', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->addIndex(['connect_key_id'], ['name' => 'flute_servers_index_connect_key_id_6aff3d496f454', 'unique' => false])
        ->update();
    }

    public function down(): void
    {
        $this->table('servers')
        ->dropIndex(['connect_key_id'])
        ->dropColumn('connect_key_id')
        ->update();
    }
}
