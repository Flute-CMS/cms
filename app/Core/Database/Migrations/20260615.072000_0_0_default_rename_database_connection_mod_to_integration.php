<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Rename DatabaseConnection.mod → integration.
 *
 * `integration` is the integration KEY — what an external DB is FOR (SourceBans,
 * a role-delivery plugin, cs2stats…). This removes the long-standing clash with Server.mod
 * (the GAME type), which is left untouched.
 *
 * Done as a real column RENAME so production data is preserved (the auto-diff
 * generator would have dropped+added the column, losing every row).
 *
 * Idempotent: the dev schema auto-sync (SyncTables) can already have applied the
 * change before migrations run on boot, so we rename ONLY when the old column is
 * still present — otherwise the migration no-ops instead of failing on a missing
 * `mod` column. MySQL/MariaDB preserve the (mod,dbname) index across the rename.
 */
class OrmDefaultRenameDatabaseConnectionModToIntegration extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $table = $this->database()->table('database_connections');

        if ($table->hasColumn('mod') && !$table->hasColumn('integration')) {
            $this->table('database_connections')
                ->renameColumn('mod', 'integration')
                ->update();
        }
    }

    public function down(): void
    {
        $table = $this->database()->table('database_connections');

        if ($table->hasColumn('integration') && !$table->hasColumn('mod')) {
            $this->table('database_connections')
                ->renameColumn('integration', 'mod')
                ->update();
        }
    }
}
