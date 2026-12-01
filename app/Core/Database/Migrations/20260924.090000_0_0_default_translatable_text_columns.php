<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Admin texts that can be translated store a JSON map of every site language
 * ({"en":…,"ru":…}); 255 characters is too little for that, so these become text.
 */
class OrmDefaultTranslatableTextColumns extends Migration
{
    protected const DATABASE = 'default';

    private const COLUMNS = [
        'pages' => 'title',
        'footer_socials' => 'name',
        'notification_templates' => 'title',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            $this->table($table)->alterColumn($column, 'text', ['nullable' => false])->update();
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            $this->table($table)->alterColumn($column, 'string', ['nullable' => false, 'length' => 255])->update();
        }
    }
}
