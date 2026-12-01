<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class ProfileEffectsAddLayers extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (
            !$this->database()->hasTable('profile_effects')
            || $this->database()->table('profile_effects')->hasColumn('layers')
        ) {
            return;
        }

        $this->table('profile_effects')
        ->addColumn('layers', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        if (
            !$this->database()->hasTable('profile_effects')
            || !$this->database()->table('profile_effects')->hasColumn('layers')
        ) {
            return;
        }

        $this->table('profile_effects')
        ->dropColumn('layers')
        ->update();
    }
}
