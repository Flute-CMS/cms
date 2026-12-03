<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultD23b9914bbab2cb0db7b23c0d549e8b0 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('section_pages')
        ->addColumn('legacy_page_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('migration_state', 'string', ['nullable' => false, 'defaultValue' => '', 'size' => 255, 'comment' => ''])
        ->addColumn('visible_only_for_guests', 'boolean', [
            'nullable' => false,
            'defaultValue' => false,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('visible_only_for_logged_in', 'boolean', [
            'nullable' => false,
            'defaultValue' => false,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('permissions', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['legacy_page_id'], ['name' => 'flute_section_pages_index_legacy_page_id_6a5a08ab8b0aa', 'unique' => true])
        ->update();
    }

    public function down(): void
    {
        $this->table('section_pages')
        ->dropIndex(['legacy_page_id'])
        ->dropColumn('legacy_page_id')
        ->dropColumn('migration_state')
        ->dropColumn('visible_only_for_guests')
        ->dropColumn('visible_only_for_logged_in')
        ->dropColumn('permissions')
        ->update();
    }
}
