<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault86b6bcfb041b537adb637a80e1a9e328 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('announcements')
        ->addColumn('button_style', 'enum', [
            'nullable' => false,
            'defaultValue' => 'primary',
            'values' => ['primary', 'secondary', 'link'],
            'comment' => '',
        ])
        ->addColumn('button_new_tab', 'boolean', [
            'nullable' => false,
            'defaultValue' => false,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('button_icon', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('secondary_button_label', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('secondary_button_url', 'string', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 255,
            'comment' => '',
        ])
        ->addColumn('secondary_button_style', 'enum', [
            'nullable' => false,
            'defaultValue' => 'secondary',
            'values' => ['primary', 'secondary', 'link'],
            'comment' => '',
        ])
        ->addColumn('secondary_button_new_tab', 'boolean', [
            'nullable' => false,
            'defaultValue' => false,
            'size' => 1,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('secondary_button_icon', 'string', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 255,
            'comment' => '',
        ])
        ->addColumn('url', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('icon', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $this->table('announcements')
        ->dropColumn('button_style')
        ->dropColumn('button_new_tab')
        ->dropColumn('button_icon')
        ->dropColumn('secondary_button_label')
        ->dropColumn('secondary_button_url')
        ->dropColumn('secondary_button_style')
        ->dropColumn('secondary_button_new_tab')
        ->dropColumn('secondary_button_icon')
        ->dropColumn('url')
        ->dropColumn('icon')
        ->update();
    }
}
