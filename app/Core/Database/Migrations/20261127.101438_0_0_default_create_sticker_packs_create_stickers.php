<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault4ab3a2a7f9df60805c7bddd890420c5e extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('sticker_packs')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('title', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('position', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('enabled', 'boolean', [
            'nullable' => false,
            'defaultValue' => true,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('roles', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('source', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 96, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['position'], ['name' => 'flute_sticker_packs_index_position_6b09580ead205', 'unique' => false])
        ->addIndex(['source'], ['name' => 'flute_sticker_packs_index_source_6b09580ead20e', 'unique' => true])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('stickers')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('pack_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('kind', 'string', ['nullable' => false, 'defaultValue' => 'image', 'size' => 16, 'comment' => ''])
        ->addColumn('file', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('still', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('emoji', 'string', ['nullable' => false, 'defaultValue' => '', 'size' => 32, 'comment' => ''])
        ->addColumn('position', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('source_id', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['pack_id', 'position'], ['name' => 'flute_stickers_index_pack_id_position_6b09580ead670', 'unique' => false])
        ->addIndex(['pack_id', 'source_id'], [
            'name' => 'flute_stickers_index_pack_id_source_id_6b09580ead675',
            'unique' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('stickers')->drop();
        $this->table('sticker_packs')->drop();
    }
}
