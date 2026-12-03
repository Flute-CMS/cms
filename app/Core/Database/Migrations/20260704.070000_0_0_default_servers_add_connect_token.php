<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class ServersAddConnectToken extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('servers')) {
            return;
        }

        $schema = $this->database()->table('servers')->getSchema();

        if (!$schema->hasColumn('connect_token')) {
            $this->table('servers')
                ->addColumn('connect_token', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 128])
                ->addIndex(['connect_token'], ['name' => 'idx_servers_connect_token', 'unique' => false])
                ->update();
        }

        if (!$this->database()->table('servers')->getSchema()->hasColumn('connect_token_prefix')) {
            $this->table('servers')
                ->addColumn('connect_token_prefix', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32])
                ->update();
        }
    }

    public function down(): void
    {
        if (!$this->database()->hasTable('servers')) {
            return;
        }

        $schema = $this->database()->table('servers')->getSchema();

        if ($schema->hasColumn('connect_token')) {
            $this->table('servers')->dropColumn('connect_token')->update();
        }
        if ($this->database()->table('servers')->getSchema()->hasColumn('connect_token_prefix')) {
            $this->table('servers')->dropColumn('connect_token_prefix')->update();
        }
    }
}
