<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class StudioSeenAtAndSiteDraftPrevious extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->table('users')->hasColumn('studio_seen_at')) {
            $this->table('users')
                ->addColumn('studio_seen_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->update();
        }

        if (
            $this->database()->hasTable('site_drafts')
            && !$this->database()->table('site_drafts')->hasColumn('previous')
        ) {
            $this->table('site_drafts')
                ->addColumn('previous', 'longText', ['nullable' => true, 'defaultValue' => null])
                ->update();
        }
    }

    public function down(): void
    {
        if ($this->database()->table('users')->hasColumn('studio_seen_at')) {
            $this->table('users')->dropColumn('studio_seen_at')->update();
        }

        if (
            $this->database()->hasTable('site_drafts')
            && $this->database()->table('site_drafts')->hasColumn('previous')
        ) {
            $this->table('site_drafts')->dropColumn('previous')->update();
        }
    }
}
