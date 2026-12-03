<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Add `visibleOnlyForGuests` / `visibleOnlyForLoggedIn` to `pages`.
 *
 * Mirrors the long-standing visibility pair on `NavbarItem`. Previously a navbar
 * item could be hidden from guests, but the underlying Page route had no
 * matching guard — anyone with the direct URL could still load it. The new
 * columns let PageController enforce the same rule at request time.
 *
 * Idempotent: the dev schema auto-sync (SyncTables) might already have added
 * these columns from the entity attributes before this runs in CI/PROD; we add
 * each one only when missing.
 */
class OrmDefaultAddPageVisibilityFlags extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $table = $this->database()->table('pages');

        $blueprint = $this->table('pages');
        $touched = false;

        if (!$table->hasColumn('visibleOnlyForGuests')) {
            $blueprint->addColumn('visibleOnlyForGuests', 'boolean', ['default' => false]);
            $touched = true;
        }

        if (!$table->hasColumn('visibleOnlyForLoggedIn')) {
            $blueprint->addColumn('visibleOnlyForLoggedIn', 'boolean', ['default' => false]);
            $touched = true;
        }

        if ($touched) {
            $blueprint->update();
        }
    }

    public function down(): void
    {
        $table = $this->database()->table('pages');

        $blueprint = $this->table('pages');
        $touched = false;

        if ($table->hasColumn('visibleOnlyForLoggedIn')) {
            $blueprint->dropColumn('visibleOnlyForLoggedIn');
            $touched = true;
        }

        if ($table->hasColumn('visibleOnlyForGuests')) {
            $blueprint->dropColumn('visibleOnlyForGuests');
            $touched = true;
        }

        if ($touched) {
            $blueprint->update();
        }
    }
}
