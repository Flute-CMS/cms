<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * `announcements` (site bar / pop-up on a schedule) and
 * `announcement_dismissals` (per-user "do not show again").
 */
class OrmDefaultCreateAnnouncements extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('announcements')) {
            $this->table('announcements')
            ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'size' => 11, 'autoIncrement' => true])
            ->addColumn('type', 'enum', ['nullable' => false, 'defaultValue' => 'bar', 'values' => ['bar', 'popup']])
            ->addColumn('status', 'enum', ['nullable' => false, 'defaultValue' => 'draft', 'values' => ['draft', 'published']])
            ->addColumn('title', 'text', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('text', 'text', ['nullable' => false, 'defaultValue' => null])
            ->addColumn('after_text', 'text', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('button_label', 'text', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('button_url', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255])
            ->addColumn('image', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255])
            ->addColumn('style', 'enum', [
                'nullable' => false,
                'defaultValue' => 'neutral',
                'values' => ['neutral', 'accent', 'warning', 'success'],
            ])
            ->addColumn('countdown_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('starts_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('ends_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('audience', 'enum', [
                'nullable' => false,
                'defaultValue' => 'all',
                'values' => ['all', 'guests', 'users', 'roles'],
            ])
            ->addColumn('roles', 'text', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('pages_mode', 'enum', ['nullable' => false, 'defaultValue' => 'all', 'values' => ['all', 'only', 'except']])
            ->addColumn('pages', 'text', ['nullable' => true, 'defaultValue' => null])
            ->addColumn('dismissible', 'boolean', ['nullable' => false, 'defaultValue' => true])
            ->addColumn('dismiss_scope', 'enum', ['nullable' => false, 'defaultValue' => 'browser', 'values' => ['browser', 'user']])
            ->addColumn('priority', 'integer', ['nullable' => false, 'defaultValue' => 0, 'size' => 11])
            ->addColumn('popup_trigger', 'enum', ['nullable' => false, 'defaultValue' => 'load', 'values' => ['load', 'delay', 'exit']])
            ->addColumn('popup_delay', 'integer', ['nullable' => false, 'defaultValue' => 5, 'size' => 11])
            ->addColumn('frequency', 'enum', [
                'nullable' => false,
                'defaultValue' => 'once',
                'values' => ['once', 'session', 'always'],
            ])
            ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
            ->addIndex(['status', 'ends_at'], ['name' => 'flute_announcements_index_status_ends_at'])
            ->setPrimaryKeys(['id'])
            ->create();
        }

        if (!$this->database()->hasTable('announcement_dismissals')) {
            $this->table('announcement_dismissals')
            ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'size' => 11, 'autoIncrement' => true])
            ->addColumn('announcement_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'size' => 11])
            ->addColumn('user_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'size' => 11])
            ->addColumn('hash', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 16])
            ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null])
            ->addIndex(['user_id', 'announcement_id'], [
                'name' => 'flute_announcement_dismissals_index_user_id_announcement_id',
                'unique' => true,
            ])
            ->setPrimaryKeys(['id'])
            ->create();
        }
    }

    public function down(): void
    {
        foreach (['announcement_dismissals', 'announcements'] as $table) {
            if ($this->database()->hasTable($table)) {
                $this->table($table)->drop();
            }
        }
    }
}
