<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications;

use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastDraft;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastRecipientResolver;
use Flute\Tests\Support\FluteTestCase;

final class NotificationAdminInputNormalizationTest extends FluteTestCase
{
    public function test_broadcast_id_list_rejects_nested_arrays_and_partial_numeric_strings(): void
    {
        $resolver = new BroadcastRecipientResolver();

        self::assertSame([12, 15], $resolver->normalizeIdList(['12', ['13'], '14abc', 0, 15, '0015']));
    }

    public function test_broadcast_url_rejects_non_scalar_payloads_without_warning(): void
    {
        // Non-scalar payloads resolve to null: rejected, never thrown.
        self::assertNull($this->normalizeUrl([['https://example.com']]));
        self::assertNull($this->normalizeUrl([new \stdClass()]));
        self::assertNull($this->normalizeUrl(['   ']));
        self::assertSame('/profile', $this->normalizeUrl(['/profile']));
    }

    private function normalizeUrl(array $arguments): mixed
    {
        return BroadcastDraft::normalizeUrl(...$arguments);
    }
}
