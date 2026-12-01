<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/** Data only: a button leading off the site opened a new tab before the switch existed and keeps doing so. */
class OrmDefaultFillAnnouncementsButtonNewTab extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()
            ->update('announcements', ['button_new_tab' => true])
            ->where('button_url', 'like', 'http%')
            ->run();
    }

    public function down(): void
    {
    }
}
