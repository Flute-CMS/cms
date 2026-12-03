<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Hand-written in generate:migration form: сырой diff тащит дрейф dev-БД,
 * поэтому миграция scoped только на section_pages (прецедент: crash-tables,
 * widen_builder_revision_schema).
 */
class OrmDefaultCreateSectionPagesTable extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if ($this->database()->hasTable('section_pages')) {
            return;
        }

        $this->table('section_pages')
            ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'size' => 11, 'autoIncrement' => true, 'unsigned' => false, 'zerofill' => false, 'comment' => ''])
            ->addColumn('name', 'string', ['nullable' => false, 'defaultValue' => '', 'size' => 190, 'comment' => 'Internal Studio name; never published.'])
            ->addColumn('slug', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 190, 'comment' => 'Denormalized published.meta.slug; NULL until first publish.'])
            ->addColumn('draft', 'longText', ['nullable' => false, 'comment' => 'Snapshot JSON {version, meta, sections}.'])
            ->addColumn('published', 'longText', ['nullable' => true, 'defaultValue' => null, 'comment' => 'Published snapshot JSON; NULL until first publish.'])
            ->addColumn('revision', 'integer', ['nullable' => false, 'defaultValue' => 0, 'comment' => 'Optimistic-lock version of the whole row; bumped only by CAS updates.'])
            ->addColumn('published_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP', 'comment' => ''])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
            ->addIndex(['slug'], ['name' => 'flute_section_pages_index_slug', 'unique' => true])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('section_pages')->drop();
    }
}
