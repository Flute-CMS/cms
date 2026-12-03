<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultA5f1eafc93a82a8fa1d1bea627b1948d extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('section_zones')
        ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('key', 'string', ['nullable' => false, 'defaultValue' => '', 'size' => 255, 'comment' => ''])
        ->addColumn('draft', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('published', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('revision', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('published_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['key'], ['name' => 'flute_section_zones_index_key_6a591a8954e97', 'unique' => true])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('section_zones')->drop();
    }
}
