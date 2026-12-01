<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefault5efe47c32c95896cbde15af93b6ccd2a extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('market_prices')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('app_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('source', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 16, 'comment' => ''])
        ->addColumn('currency', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 3, 'comment' => ''])
        ->addColumn('name', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 190, 'comment' => ''])
        ->addColumn('price', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('volume', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('updated_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['app_id', 'source', 'currency', 'name'], ['name' => '64f6da66d82c2cc6405254e6c02f9a34', 'unique' => true])
        ->addIndex(['updated_at'], ['name' => 'flute_market_prices_index_updated_at_6ad156e343a97', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('market_prices')->drop();
    }
}
