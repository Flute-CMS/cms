<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateStaffNotes extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('staff_notes')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('subject_type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 16, 'comment' => ''])
        ->addColumn('subject_key', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 200, 'comment' => ''])
        ->addColumn('author_user_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('text', 'text', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['subject_type', 'subject_key', 'created_at'], [
            'name' => 'fc09a7d9ee27eb35a2c62c1207476b26',
            'unique' => false,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('staff_notes')->drop();
    }
}
