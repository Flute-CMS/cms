<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault90e0c483a0ce2fad750a27061aaaf625 extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('email_templates')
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
        ->addColumn('template_key', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 191, 'comment' => ''])
        ->addColumn('locale', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 16, 'comment' => ''])
        ->addColumn('subject', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('preheader', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('body', 'longText', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['template_key', 'locale'], [
            'name' => 'flute_email_templates_index_template_key_locale_6ab2e125a25b5',
            'unique' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('email_templates')->drop();
    }
}
