<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreatePlayersTables extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('players')) {
            $this->table('players')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255])
                ->addColumn('created_at', 'datetime', ['nullable' => false])
                ->addColumn('last_seen_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addIndex(['last_seen_at'], ['name' => 'idx_players_last_seen', 'unique' => false])
                ->create();
        }

        if (!$this->database()->hasTable('player_identities')) {
            $this->table('player_identities')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('player_id', 'integer', ['nullable' => false])
                ->addColumn('type', 'string', ['nullable' => false, 'size' => 32])
                ->addColumn('external_ref', 'string', ['nullable' => false, 'size' => 255])
                ->addColumn('meta', 'json', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('created_at', 'datetime', ['nullable' => false])
                ->addIndex(['type', 'external_ref'], ['name' => 'idx_player_identities_type_ref', 'unique' => true])
                ->addIndex(['external_ref'], ['name' => 'idx_player_identities_ref', 'unique' => false])
                ->addIndex(['player_id'], ['name' => 'idx_player_identities_player', 'unique' => false])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('player_identities')) {
            $this->table('player_identities')->drop();
        }
        if ($this->database()->hasTable('players')) {
            $this->table('players')->drop();
        }
    }
}
