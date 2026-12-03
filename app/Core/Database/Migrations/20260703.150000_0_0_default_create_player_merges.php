<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreatePlayerMerges extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('player_merges')) {
            $this->table('player_merges')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('winner_id', 'integer', ['nullable' => false])
                ->addColumn('loser_id', 'integer', ['nullable' => false])
                ->addColumn('snapshot', 'json', ['nullable' => false])
                ->addColumn('actor_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('created_at', 'datetime', ['nullable' => false])
                ->addColumn('undone_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addIndex(['winner_id'], ['name' => 'idx_player_merges_winner', 'unique' => false])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('player_merges')) {
            $this->table('player_merges')->drop();
        }
    }
}
