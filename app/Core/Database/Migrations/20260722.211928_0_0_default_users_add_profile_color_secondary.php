<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class UsersAddProfileColorSecondary extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $names = array_map(static fn ($c) => $c->getName(), $this->database()->table('users')->getColumns());

        if (!in_array('profile_color_secondary', $names, true)) {
            $this->table('users')
                ->addColumn('profile_color_secondary', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255])
                ->update();
        }
    }

    public function down(): void
    {
        $names = array_map(static fn ($c) => $c->getName(), $this->database()->table('users')->getColumns());

        if (in_array('profile_color_secondary', $names, true)) {
            $this->table('users')->dropColumn('profile_color_secondary')->update();
        }
    }
}
