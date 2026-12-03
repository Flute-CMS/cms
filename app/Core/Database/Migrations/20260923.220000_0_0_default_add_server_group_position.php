<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Add `position` to `server_groups`: the order groups are listed in on the
 * servers page (reordered from the group header). Existing groups start at 0
 * and fall back to name order.
 */
class OrmDefaultAddServerGroupPosition extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->table('server_groups')->hasColumn('position')) {
            return;
        }

        $this->table('server_groups')
            ->addColumn('position', 'integer', ['nullable' => false, 'default' => 0])
            ->update();
    }

    public function down(): void
    {
        if (!$this->database()->table('server_groups')->hasColumn('position')) {
            return;
        }

        $this->table('server_groups')->dropColumn('position')->update();
    }
}
