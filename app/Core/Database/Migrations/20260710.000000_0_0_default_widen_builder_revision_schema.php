<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Widen the builder revision schema columns from TEXT (64 KiB) to LONGTEXT.
 *
 * These columns hold the full serialized page/layout/symbol document; a TEXT
 * column silently truncates any document over ~64 KiB on save, corrupting the
 * primary content store. Matches the longText already used by pattern /
 * template-part revisions. Hand-scoped to the three columns only.
 */
class WidenBuilderRevisionSchema extends Migration
{
    protected const DATABASE = 'default';

    private const TABLES = [
        'builder_page_revisions',
        'builder_layout_revisions',
        'builder_symbol_revisions',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if ($this->database()->hasTable($table)) {
                $this->table($table)
                    ->alterColumn('schema', 'longText', ['nullable' => false])
                    ->update();
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if ($this->database()->hasTable($table)) {
                $this->table($table)
                    ->alterColumn('schema', 'text', ['nullable' => false])
                    ->update();
            }
        }
    }
}
