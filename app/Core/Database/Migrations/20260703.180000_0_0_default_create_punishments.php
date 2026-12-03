<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreatePunishments extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('punishments')) {
            return;
        }

        $this->table('punishments')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('player_id', 'integer', ['nullable' => false])
            ->addColumn('type', 'string', ['nullable' => false, 'size' => 16])
            ->addColumn('scope', 'string', ['nullable' => false, 'size' => 16, 'defaultValue' => 'global'])
            ->addColumn('scope_id', 'integer', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('server_id', 'integer', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('reason', 'string', ['nullable' => false])
            ->addColumn('issuer_id', 'integer', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('duration', 'integer', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('expires_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('status', 'string', ['nullable' => false, 'size' => 16, 'defaultValue' => 'active'])
            ->addColumn('removed_by_id', 'integer', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('removed_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('remove_reason', 'string', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('evidence', 'json', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('source', 'string', ['nullable' => false, 'size' => 32, 'defaultValue' => 'manual'])
            ->addColumn('external_id', 'string', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addIndex(['server_id', 'status', 'created_at'], ['name' => 'idx_punishments_server_status_created', 'unique' => false])
            ->addIndex(['player_id', 'created_at'], ['name' => 'idx_punishments_player_created', 'unique' => false])
            ->addIndex(['type', 'status'], ['name' => 'idx_punishments_type_status', 'unique' => false])
            ->addIndex(['source', 'external_id'], ['name' => 'idx_punishments_source_external', 'unique' => false])
            ->create();
    }

    public function down(): void
    {
        if ($this->database()->hasTable('punishments')) {
            $this->table('punishments')->drop();
        }
    }
}
