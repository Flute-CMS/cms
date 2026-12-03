<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultF98ebcee5ac32b8b5ce45de635af1c0c extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('avatar_frames')
        ->addColumn('kind', 'enum', [
            'nullable' => false,
            'defaultValue' => 'avatar',
            'values' => ['avatar', 'profile'],
            'comment' => '',
        ])
        ->addColumn('price', 'decimal', [
            'nullable' => false,
            'defaultValue' => 0,
            'comment' => '',
            'precision' => 10,
            'scale' => 2,
        ])
        ->addIndex(['kind'], ['name' => 'flute_avatar_frames_index_kind_6ab2ca1c6c6aa', 'unique' => false])
        ->update();
        $this->table('users')
        ->addColumn('profile_frame_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('nickname_style_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->update();
        $this->table('user_cosmetics')
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP', 'comment' => ''])
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('kind', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->addColumn('item_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('source', 'enum', [
            'nullable' => false,
            'defaultValue' => 'grant',
            'values' => ['purchase', 'grant', 'free'],
            'comment' => '',
        ])
        ->addColumn('price_paid', 'decimal', [
            'nullable' => false,
            'defaultValue' => 0,
            'comment' => '',
            'precision' => 10,
            'scale' => 2,
        ])
        ->addColumn('user_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['user_id'], ['name' => 'flute_user_cosmetics_index_user_id_6ab2ca1c6be22', 'unique' => false])
        ->addIndex(['user_id', 'kind', 'item_id'], [
            'name' => 'flute_user_cosmetics_index_user_id_kind_item_id_6ab2ca1c6c690',
            'unique' => true,
        ])
        ->addIndex(['kind', 'item_id'], ['name' => 'flute_user_cosmetics_index_kind_item_id_6ab2ca1c6c695', 'unique' => false])
        ->addForeignKey(['user_id'], 'users', ['id'], [
            'name' => 'flute_user_cosmetics_foreign_user_id_6ab2ca1c6be2c',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('nickname_styles')
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP', 'comment' => ''])
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('name', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('slug', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('css', 'text', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('font', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('active', 'boolean', [
            'nullable' => false,
            'defaultValue' => true,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('sort', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('price', 'decimal', [
            'nullable' => false,
            'defaultValue' => 0,
            'comment' => '',
            'precision' => 10,
            'scale' => 2,
        ])
        ->addIndex(['slug'], ['name' => 'flute_nickname_styles_index_slug_6ab2ca1c6c6d8', 'unique' => true])
        ->addIndex(['active', 'sort'], ['name' => 'flute_nickname_styles_index_active_sort_6ab2ca1c6c6dc', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('profile_effects')
        ->addColumn('price', 'decimal', [
            'nullable' => false,
            'defaultValue' => 0,
            'comment' => '',
            'precision' => 10,
            'scale' => 2,
        ])
        ->update();
    }

    public function down(): void
    {
        $this->table('profile_effects')
        ->dropColumn('price')
        ->update();
        $this->table('nickname_styles')->drop();
        $this->table('user_cosmetics')->drop();
        $this->table('users')
        ->dropColumn('profile_frame_id')
        ->dropColumn('nickname_style_id')
        ->update();
        $this->table('avatar_frames')
        ->dropIndex(['kind'])
        ->dropColumn('kind')
        ->dropColumn('price')
        ->update();
    }
}
