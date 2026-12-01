<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class UsersAddProfileEffectId extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $names = array_map(static fn ($c) => $c->getName(), $this->database()->table('users')->getColumns());

        if (!in_array('profile_effect_id', $names, true)) {
            $this->table('users')
                ->addColumn('profile_effect_id', 'integer', ['nullable' => true, 'defaultValue' => null])
                ->update();
        }
    }

    public function down(): void
    {
        $names = array_map(static fn ($c) => $c->getName(), $this->database()->table('users')->getColumns());

        if (in_array('profile_effect_id', $names, true)) {
            $this->table('users')->dropColumn('profile_effect_id')->update();
        }
    }
}
