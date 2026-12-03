<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreatePanelConnections extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('panel_connections')) {
            $this->table('panel_connections')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('name', 'string', ['nullable' => false, 'size' => 255])
                ->addColumn('type', 'string', ['nullable' => false, 'size' => 32, 'defaultValue' => 'pterodactyl'])
                ->addColumn('url', 'string', ['nullable' => false, 'size' => 255])
                ->addColumn('application_key', 'text', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('client_key', 'text', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('enabled', 'boolean', ['nullable' => false, 'defaultValue' => true])
                ->addColumn('created_at', 'datetime', ['nullable' => false])
                ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addIndex(['enabled'], ['name' => 'idx_panel_connections_enabled', 'unique' => false])
                ->create();
        }

        $servers = $this->table('servers');
        if (!$servers->getSchema()->hasColumn('panel_connection_id')) {
            $servers->addColumn('panel_connection_id', 'integer', ['nullable' => true, 'defaultValue' => null]);
        }
        if (!$servers->getSchema()->hasColumn('panel_identifier')) {
            $servers->addColumn('panel_identifier', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64]);
        }
        $servers->update();
    }

    public function down(): void
    {
        $servers = $this->table('servers');
        if ($servers->getSchema()->hasColumn('panel_identifier')) {
            $servers->dropColumn('panel_identifier');
        }
        if ($servers->getSchema()->hasColumn('panel_connection_id')) {
            $servers->dropColumn('panel_connection_id');
        }
        $servers->update();

        if ($this->database()->hasTable('panel_connections')) {
            $this->table('panel_connections')->drop();
        }
    }
}
