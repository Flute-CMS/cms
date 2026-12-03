<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class UserRolesAddExpiresAt extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('user_roles')
            && !$this->database()->table('user_roles')->getSchema()->hasColumn('expires_at')) {
            $this->table('user_roles')
                ->addColumn('expires_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addIndex(['expires_at'], ['name' => 'user_roles_expires_at_index'])
                ->update();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('user_roles')
            && $this->database()->table('user_roles')->getSchema()->hasColumn('expires_at')) {
            $this->table('user_roles')->dropColumn('expires_at')->update();
        }
    }
}
