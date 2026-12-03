<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreatePlayerSessionsPlayerServerTimePlayerDailyTime extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('player_sessions')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('player_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('server_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('identity_type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->addColumn('identity_value', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('started_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('last_seen_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('ended_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('seconds', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('source', 'string', ['nullable' => false, 'defaultValue' => 'sync', 'size' => 8, 'comment' => ''])
        ->addIndex(['server_id', 'ended_at'], [
            'name' => 'flute_player_sessions_index_server_id_ended_at_6ac8ead57c965',
            'unique' => false,
        ])
        ->addIndex(['player_id', 'started_at'], [
            'name' => 'flute_player_sessions_index_player_id_started_at_6ac8ead57c968',
            'unique' => false,
        ])
        ->addIndex(['ended_at'], ['name' => 'flute_player_sessions_index_ended_at_6ac8ead57c96b', 'unique' => false])
        ->addIndex(['server_id', 'identity_type', 'identity_value', 'started_at'], [
            'name' => '86d23146f076ebe38806857f6dc55386',
            'unique' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('player_server_time')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('player_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('server_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('seconds', 'bigInteger', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 20,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('sessions', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('first_seen_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('last_seen_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['player_id', 'server_id'], [
            'name' => 'flute_player_server_time_index_player_id_server_id_6ac8ead57c850',
            'unique' => true,
        ])
        ->addIndex(['server_id', 'seconds'], [
            'name' => 'flute_player_server_time_index_server_id_seconds_6ac8ead57c854',
            'unique' => false,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('player_daily_time')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('player_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('server_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('day', 'date', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('seconds', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('sessions', 'integer', [
            'nullable' => false,
            'defaultValue' => 0,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addIndex(['player_id', 'server_id', 'day'], ['name' => 'b30781ddcbb9ced8a67ac3e5fec51b36', 'unique' => true])
        ->addIndex(['day', 'server_id', 'seconds'], ['name' => '8f3fdfd7a1b8aa0626d5b8081c913383', 'unique' => false])
        ->addIndex(['day'], ['name' => 'flute_player_daily_time_index_day_6ac8ead57c7e9', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('player_daily_time')->drop();
        $this->table('player_server_time')->drop();
        $this->table('player_sessions')->drop();
    }
}
