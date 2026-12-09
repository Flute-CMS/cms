<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\Support;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class AdminAuditRecorderTest extends FluteTestCase
{
    public function test_read_only_action_names_are_not_mutating(): void
    {
        self::assertFalse(AdminAuditRecorder::isMutatingAction('openEditRole'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('checkUpdates'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('refreshModules'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('downloadBackup'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('testDbConnection'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('editPage'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('addBlock'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('askDeleteExample'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('pickProvider'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('status'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('state'));
        self::assertTrue(AdminAuditRecorder::isMutatingAction('statusToggle'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('createCurrency'));
        self::assertFalse(AdminAuditRecorder::isMutatingAction('createPage'));
    }

    public function test_mutating_create_actions_remain_audited(): void
    {
        self::assertTrue(AdminAuditRecorder::isMutatingAction('create'));
        self::assertTrue(AdminAuditRecorder::isMutatingAction('createBackup'));
        self::assertTrue(AdminAuditRecorder::isMutatingAction('createGateway'));
    }

    public function test_mutating_action_names_are_detected(): void
    {
        self::assertTrue(AdminAuditRecorder::isMutatingAction('deleteRole'));
        self::assertTrue(AdminAuditRecorder::isMutatingAction('saveUser'));
        self::assertTrue(AdminAuditRecorder::isMutatingAction('bulkDeleteUsers'));
        self::assertTrue(AdminAuditRecorder::isMutatingAction('clearRedirectsCache'));
    }

    public function test_sensitive_input_keys_are_redacted(): void
    {
        $recorder = new AdminAuditRecorder();
        $sanitized = $recorder->sanitizeInput([
            'name' => 'demo',
            'password' => 'secret',
            'permissions' => ['admin.boss'],
            'nested' => ['api_key' => 'abc', 'count' => 2],
        ]);

        self::assertSame('demo', $sanitized['name']);
        self::assertSame('[redacted]', $sanitized['password']);
        self::assertSame(['admin.boss'], $sanitized['permissions']);
        self::assertSame('[redacted]', $sanitized['nested']['api_key']);
        self::assertSame(2, $sanitized['nested']['count']);
    }

    public function test_envelope_preserves_payload_without_request_context(): void
    {
        $recorder = new AdminAuditRecorder();

        self::assertSame(['tab' => 'general'], $recorder->envelope(['tab' => 'general']));
        self::assertNull($recorder->envelope(null));
        self::assertSame([], $recorder->envelope([]));
        self::assertSame(['tab' => 'general'], $recorder->envelope(['tab' => 'general', 'gone' => null]));
    }

    public function test_a_file_becomes_a_marker_and_objects_are_dropped(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'audit');
        $file = new UploadedFile($path, 'proof.png', test: true);

        try {
            self::assertSame(
                ['proof' => '[file]', 'note' => null, 'n' => 3],
                ( new AdminAuditRecorder() )->sanitizeInput([
                    'proof' => $file,
                    'note' => null,
                    'n' => 3,
                    'thing' => new \stdClass(),
                ]),
            );
        } finally {
            unlink($path);
        }
    }
}
