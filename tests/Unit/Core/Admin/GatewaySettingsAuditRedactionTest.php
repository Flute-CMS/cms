<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Tests\Support\FluteTestCase;

/**
 * Prefixed or camelCased secret settings must still be redacted from the audit trail, not only exact key names.
 */
final class GatewaySettingsAuditRedactionTest extends FluteTestCase
{
    public function test_prefixed_gateway_secret_settings_are_redacted(): void
    {
        $recorder = new AdminAuditRecorder();

        $sanitized = $recorder->sanitizeInput([
            'name' => 'Stripe',
            'settings__secretKey' => 'sk_live_abc123',
            'settings__apiKey' => 'live_key_xyz',
            'settings__webhookSecret' => 'whsec_abcdef',
            'settings__password' => 'hunter2',
            'settings__accessToken' => 'tok_live_987',
            'settings__testMode' => true,
        ]);

        self::assertSame('Stripe', $sanitized['name']);
        self::assertSame('[redacted]', $sanitized['settings__secretKey']);
        self::assertSame('[redacted]', $sanitized['settings__apiKey']);
        self::assertSame('[redacted]', $sanitized['settings__webhookSecret']);
        self::assertSame('[redacted]', $sanitized['settings__password']);
        self::assertSame('[redacted]', $sanitized['settings__accessToken']);
        // Non-secret settings (e.g. a testMode toggle) are not swept up by the guard.
        self::assertSame(true, $sanitized['settings__testMode']);
    }
}
