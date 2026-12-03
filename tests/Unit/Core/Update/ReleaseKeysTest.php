<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Security\ReleaseKeys;
use Flute\Core\Update\Security\ReleaseSignature;
use Flute\Tests\Support\FluteTestCase;

final class ReleaseKeysTest extends FluteTestCase
{
    private const PUB = 'Y29yZS1wdWJsaWMta2V5LXRoaXJ0eS10d28tYnl0ZXM=';

    private const PUB2 = 'cGFja2FnZXMtcHVibGljLWtleS10aGlydHktdHdvYmI=';

    public function test_a_core_key_verifies_only_the_engine_and_a_packages_key_everything_else(): void
    {
        $keys = new ReleaseKeys([
            'c1' => ['key' => self::PUB, 'scope' => 'core'],
            'p1' => ['key' => self::PUB2, 'scope' => 'packages'],
        ]);

        self::assertSame(self::PUB, $keys->forSlug('c1', ReleaseSignature::CORE_SLUG));
        self::assertNull($keys->forSlug('c1', 'some-module'));
        self::assertNull($keys->forSlug('p1', ReleaseSignature::CORE_SLUG));
        self::assertSame(self::PUB2, $keys->forSlug('p1', 'some-module'));
        self::assertNull($keys->forSlug('missing', 'some-module'));
        self::assertFalse($keys->isEmpty());
    }

    public function test_a_key_with_an_unknown_scope_verifies_nothing(): void
    {
        $keys = new ReleaseKeys(['x' => ['key' => self::PUB, 'scope' => 'all']]);

        self::assertNull($keys->forSlug('x', ReleaseSignature::CORE_SLUG));
        self::assertNull($keys->forSlug('x', 'some-module'));
    }

    public function test_the_compiled_list_ships_a_core_key(): void
    {
        $keys = new ReleaseKeys();

        self::assertFalse($keys->isEmpty());
        self::assertNotEmpty(array_filter(
            ReleaseKeys::KEYS,
            static fn(array $entry): bool => (
                $entry['scope'] === 'core'
                && strlen((string) base64_decode($entry['key'], true)) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            ),
        ));
    }
}
