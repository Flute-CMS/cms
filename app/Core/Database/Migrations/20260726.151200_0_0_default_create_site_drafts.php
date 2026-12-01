<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class CreateSiteDrafts extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('site_drafts')) {
            $this->table('site_drafts')
                ->addColumn('id', 'primary', ['nullable' => false])
                ->addColumn('draft', 'longText', ['nullable' => false])
                ->addColumn('published', 'longText', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('revision', 'integer', ['nullable' => false, 'defaultValue' => 0])
                ->addColumn('editing_by', 'string', ['nullable' => true, 'size' => 255, 'defaultValue' => null])
                ->addColumn('editing_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('published_at', 'datetime', ['nullable' => true, 'defaultValue' => null])
                ->setPrimaryKeys(['id'])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('site_drafts')) {
            $this->table('site_drafts')->drop();
        }
    }
}
