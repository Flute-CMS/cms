<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Data only: an account that existed before the mark has already had its first login, so its next
 * one is not announced as the first. Safe to run twice.
 */
class OrmDefaultFillUserFirstLogins extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $prefix = $this->database()->getPrefix();

        $this->database()->execute(
            "INSERT INTO {$prefix}user_first_logins (user_id, logged_at)
            SELECT u.id, COALESCE(u.last_logged, u.created_at) FROM {$prefix}users u
            WHERE NOT EXISTS (SELECT 1 FROM {$prefix}user_first_logins f WHERE f.user_id = u.id)",
        );
    }

    public function down(): void
    {
    }
}
