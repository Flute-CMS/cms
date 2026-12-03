<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateCommentsReactions extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('comments')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('subject_type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 48, 'comment' => ''])
        ->addColumn('subject_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('parent_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('user_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('body', 'text', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('status', 'string', ['nullable' => false, 'defaultValue' => 'published', 'size' => 16, 'comment' => ''])
        ->addColumn('pinned_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('edited_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('deleted_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['subject_type', 'subject_id', 'status', 'id'], [
            'name' => '1d7766aa695ec889d6293e19083a4ff2',
            'unique' => false,
        ])
        ->addIndex(['parent_id'], ['name' => 'flute_comments_index_parent_id_6ac9589b1721c', 'unique' => false])
        ->addIndex(['user_id', 'id'], ['name' => 'flute_comments_index_user_id_id_6ac9589b1721f', 'unique' => false])
        ->addIndex(['status', 'created_at'], [
            'name' => 'flute_comments_index_status_created_at_6ac9589b17223',
            'unique' => false,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('reactions')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('subject_type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 48, 'comment' => ''])
        ->addColumn('subject_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('user_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('key', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['subject_type', 'subject_id', 'user_id', 'key'], [
            'name' => '7f0df89cce3cf35be0c69db697afe1b5',
            'unique' => true,
        ])
        ->addIndex(['subject_type', 'subject_id', 'key'], [
            'name' => 'flute_reactions_index_subject_type_subject_id_key_6ac9589b16efb',
            'unique' => false,
        ])
        ->addIndex(['user_id'], ['name' => 'flute_reactions_index_user_id_6ac9589b16f0c', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('reactions')->drop();
        $this->table('comments')->drop();
    }
}
