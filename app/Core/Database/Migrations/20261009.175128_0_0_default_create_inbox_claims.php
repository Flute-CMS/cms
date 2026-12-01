<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateInboxClaims extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('inbox_claims')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('source', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('item_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 128, 'comment' => ''])
        ->addColumn('user_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('claimed_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('touched_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['source', 'item_id'], ['name' => 'flute_inbox_claims_index_source_item_id_6ac929a0e1e48', 'unique' => true])
        ->addIndex(['user_id'], ['name' => 'flute_inbox_claims_index_user_id_6ac929a0e1e53', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('inbox_claims')->drop();
    }
}
