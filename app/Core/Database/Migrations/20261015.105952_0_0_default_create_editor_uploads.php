<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultEb4e9d96d19f0a21b8d7036e196fd55a extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('editor_uploads')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('path', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 191, 'comment' => ''])
        ->addColumn('scope', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('user_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('checked_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['path'], ['name' => 'flute_editor_uploads_index_path_6ad0b22826e0c', 'unique' => true])
        ->addIndex(['checked_at'], ['name' => 'flute_editor_uploads_index_checked_at_6ad0b22826e13', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('editor_uploads')->drop();
    }
}
