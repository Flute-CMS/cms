<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreateProfileEffects extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('profile_effects')) {
            $this->table('profile_effects')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('name', 'string', ['nullable' => false])
                ->addColumn('image', 'string', ['nullable' => false, 'size' => 500])
                ->addColumn('active', 'boolean', ['nullable' => false, 'defaultValue' => true])
                ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['active'], ['name' => 'idx_profile_effects_active', 'unique' => false])
                ->setPrimaryKeys(['id'])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('profile_effects')) {
            $this->table('profile_effects')->drop();
        }
    }
}
