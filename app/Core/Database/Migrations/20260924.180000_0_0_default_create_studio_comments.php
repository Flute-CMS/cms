<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * `studio_comments`: team comments pinned to Studio canvas blocks. Kept apart
 * from drafts — never published, never part of a version.
 */
class OrmDefaultCreateStudioComments extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('studio_comments')) {
            return;
        }

        $this->table('studio_comments')
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP', 'comment' => ''])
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
        ->addColumn('page', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 191, 'comment' => ''])
        ->addColumn('page_title', 'string', ['nullable' => false, 'defaultValue' => '', 'size' => 191, 'comment' => ''])
        ->addColumn('block', 'string', ['nullable' => false, 'defaultValue' => '', 'size' => 64, 'comment' => ''])
        ->addColumn('pin_x', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('pin_y', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('thread_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('body', 'text', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('mentions', 'json', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('resolved', 'boolean', [
            'nullable' => false,
            'defaultValue' => false,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('resolved_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('resolved_by', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('author_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['author_id'], ['name' => 'flute_studio_comments_index_author_id_6ab4f91cd6751', 'unique' => false])
        ->addIndex(['page', 'resolved'], [
            'name' => 'flute_studio_comments_index_page_resolved_6ab4f91cd6fa2',
            'unique' => false,
        ])
        ->addIndex(['thread_id'], ['name' => 'flute_studio_comments_index_thread_id_6ab4f91cd6fa6', 'unique' => false])
        ->addForeignKey(['author_id'], 'users', ['id'], [
            'name' => 'flute_studio_comments_foreign_author_id_6ab4f91cd6763',
            'delete' => 'SET NULL',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        if (!$this->database()->hasTable('studio_comments')) {
            return;
        }

        $this->table('studio_comments')->drop();
    }
}
