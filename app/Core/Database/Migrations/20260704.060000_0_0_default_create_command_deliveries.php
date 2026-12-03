<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreateCommandDeliveries extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('command_deliveries')) {
            $this->table('command_deliveries')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('server_id', 'integer', ['nullable' => false])
                ->addColumn('player_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('source_module', 'string', ['nullable' => false, 'size' => 64])
                ->addColumn('command', 'text', ['nullable' => false])
                ->addColumn('status', 'string', ['nullable' => false, 'defaultValue' => 'pending', 'size' => 16])
                ->addColumn('attempts', 'integer', ['nullable' => false, 'defaultValue' => 0])
                ->addColumn('max_attempts', 'integer', ['nullable' => false, 'defaultValue' => 3])
                ->addColumn('claim_token', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64])
                ->addColumn('last_error', 'text', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('claimed_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('executed_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP'])
                ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addIndex(['server_id', 'status'], ['name' => 'idx_command_deliveries_server_status'])
                ->addIndex(['status'], ['name' => 'idx_command_deliveries_status'])
                ->addIndex(['claim_token'], ['name' => 'idx_command_deliveries_claim_token'])
                ->addForeignKey(['server_id'], 'servers', ['id'], [
                    'name' => 'fk_command_deliveries_server',
                    'delete' => 'CASCADE',
                    'update' => 'CASCADE',
                    'indexCreate' => false,
                ])
                ->setPrimaryKeys(['id'])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('command_deliveries')) {
            $this->table('command_deliveries')->drop();
        }
    }
}
