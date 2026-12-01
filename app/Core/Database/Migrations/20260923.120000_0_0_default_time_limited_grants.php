<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Time-limited grants: `warned_at` on user_roles (the once-only "expires soon"
 * marker) and `expires_at` + `warned_at` on user_cosmetics.
 */
class TimeLimitedGrants extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $db = $this->database();

        if ($db->hasTable('user_roles') && !$db->table('user_roles')->getSchema()->hasColumn('warned_at')) {
            $this->table('user_roles')
                ->addColumn('warned_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->update();
        }

        if ($db->hasTable('user_cosmetics') && !$db->table('user_cosmetics')->getSchema()->hasColumn('expires_at')) {
            $this->table('user_cosmetics')
                ->addColumn('expires_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('warned_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addIndex(['expires_at'], ['name' => 'user_cosmetics_expires_at_index'])
                ->update();
        }
    }

    public function down(): void
    {
        $db = $this->database();

        if ($db->hasTable('user_cosmetics') && $db->table('user_cosmetics')->getSchema()->hasColumn('expires_at')) {
            $this->table('user_cosmetics')
                ->dropIndex(['expires_at'])
                ->dropColumn('expires_at')
                ->dropColumn('warned_at')
                ->update();
        }

        if ($db->hasTable('user_roles') && $db->table('user_roles')->getSchema()->hasColumn('warned_at')) {
            $this->table('user_roles')->dropColumn('warned_at')->update();
        }
    }
}
