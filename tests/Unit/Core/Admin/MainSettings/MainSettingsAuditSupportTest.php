<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\MainSettings;

use Flute\Admin\Packages\MainSettings\Services\MainSettingsAuditSupport;
use Flute\Tests\Support\FluteTestCase;

final class MainSettingsAuditSupportTest extends FluteTestCase
{
    public function test_changed_keys_detects_differences(): void
    {
        $support = new MainSettingsAuditSupport();

        $changed = $support->changedKeys(['name' => 'A', 'url' => 'https://old.test'], [
            'name' => 'B',
            'url' => 'https://old.test',
        ]);

        self::assertSame(['name'], $changed);
    }

    public function test_sensitive_keys_are_redacted_in_changed_list(): void
    {
        $support = new MainSettingsAuditSupport();

        $redacted = $support->redactSensitiveKeys(['name', 'password', 'flute_key']);

        self::assertContains('name', $redacted);
        self::assertContains('password:[redacted]', $redacted);
        self::assertContains('flute_key:[redacted]', $redacted);
    }
}
