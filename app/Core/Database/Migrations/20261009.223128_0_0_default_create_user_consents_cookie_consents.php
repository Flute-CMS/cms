<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateUserConsentsCookieConsents extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('user_consents')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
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
        ->addColumn('document', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 16, 'comment' => ''])
        ->addColumn('version', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('locale', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 8, 'comment' => ''])
        ->addColumn('source', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 16, 'comment' => ''])
        ->addColumn('ip_hash', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('accepted_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['user_id', 'document', 'accepted_at'], ['name' => '639fb098dc1a2fdfd091c19194c1c2ab', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();

        $this->table('cookie_consents')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('visitor_hash', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('categories', 'json', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('version', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('accepted_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['visitor_hash'], ['name' => 'flute_cookie_consents_index_visitor_hash_6ac96b400b1bc', 'unique' => false])
        ->addIndex(['accepted_at'], ['name' => 'flute_cookie_consents_index_accepted_at_6ac96b400b1be', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('cookie_consents')->drop();
        $this->table('user_consents')->drop();
    }
}
