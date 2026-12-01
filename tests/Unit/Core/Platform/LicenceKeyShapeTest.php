<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use Flute\Core\Platform\Client\PlatformClient;
use Flute\Tests\Support\FluteTestCase;

final class LicenceKeyShapeTest extends FluteTestCase
{
    public function test_only_a_whole_licence_key_passes(): void
    {
        $key = 'FL-' . str_repeat('0aF9', 8);

        self::assertTrue(PlatformClient::looksLikeKey($key));
        foreach (['', substr($key, 0, -1), $key . '0', $key . "\n", 'XX' . substr($key, 2)] as $other) {
            self::assertFalse(PlatformClient::looksLikeKey($other));
        }
    }
}
