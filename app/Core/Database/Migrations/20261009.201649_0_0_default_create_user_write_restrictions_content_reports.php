<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateUserWriteRestrictionsContentReports extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('user_write_restrictions')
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
        ->addColumn('scope', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 48, 'comment' => ''])
        ->addColumn('kind', 'string', ['nullable' => false, 'defaultValue' => 'restriction', 'size' => 16, 'comment' => ''])
        ->addColumn('reason', 'text', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('reason_url', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('until', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('created_by', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('origin', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('lifted_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('lifted_by', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('lift_reason', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['user_id', 'kind', 'lifted_at', 'until'], ['name' => 'bd85726ae53c4099fabd01ce1a36fb1c', 'unique' => false])
        ->addIndex(['origin'], ['name' => 'flute_user_write_restrictions_index_origin_6ac94bb11fc28', 'unique' => false])
        ->addIndex(['created_by', 'created_at'], ['name' => '2dc775b55877f945fd8be03e9270b485', 'unique' => false])
        ->addIndex(['lifted_at', 'until'], ['name' => 'eb93b65a145268c38e437dc15318fbd0', 'unique' => false])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('content_reports')
        ->addColumn('id', 'primary', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => true,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('reporter_id', 'integer', [
            'nullable' => false,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('subject_type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 48, 'comment' => ''])
        ->addColumn('subject_id', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 64, 'comment' => ''])
        ->addColumn('subject_owner_id', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('subject_title', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('subject_preview', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 500, 'comment' => ''])
        ->addColumn('reason_code', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 24, 'comment' => ''])
        ->addColumn('comment', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('status', 'string', ['nullable' => false, 'defaultValue' => 'open', 'size' => 16, 'comment' => ''])
        ->addColumn('resolved_by', 'integer', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 11,
            'autoIncrement' => false,
            'unsigned' => false,
            'zerofill' => false,
            'comment' => '',
        ])
        ->addColumn('resolved_at', 'datetime', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('resolution', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['reporter_id', 'subject_type', 'subject_id'], [
            'name' => 'b162d70df2e467b16b2cf1259e0494a0',
            'unique' => true,
        ])
        ->addIndex(['status', 'created_at'], [
            'name' => 'flute_content_reports_index_status_created_at_6ac94bb11fb4b',
            'unique' => false,
        ])
        ->addIndex(['subject_type', 'subject_id', 'status'], ['name' => 'a88d8da71a8aba8a55d786b51be78f38', 'unique' => false])
        ->addIndex(['subject_owner_id'], [
            'name' => 'flute_content_reports_index_subject_owner_id_6ac94bb11fb53',
            'unique' => false,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
    }

    public function down(): void
    {
        $this->table('content_reports')->drop();
        $this->table('user_write_restrictions')->drop();
    }
}
