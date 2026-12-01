<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Services\Fixtures\FakeFingerprintSession;
use Flute\Tests\Unit\Core\Services\Fixtures\FingerprintCheckHost;

/**
 * A password reset must also end live cookie sessions: this covers the session-side check.
 */
final class PasswordFingerprintSessionCheckTest extends FluteTestCase
{
    protected function setUp(): void
    {
        FakeFingerprintSession::$store = [];
    }

    public function test_matching_fingerprint_keeps_the_session(): void
    {
        $user = $this->makeUser('$2y$hash-old');
        FakeFingerprintSession::$store['pwd_fp'] = AuthenticationService::passwordFingerprint($user->password);

        $host = new FingerprintCheckHost($user);

        self::assertTrue($host->check());
    }

    public function test_missing_fingerprint_is_set_lazily_instead_of_logging_out(): void
    {
        $user = $this->makeUser('$2y$hash-old');
        // No 'pwd_fp' key: a session from before the check existed.

        $host = new FingerprintCheckHost($user);

        self::assertTrue($host->check());
        self::assertSame(
            AuthenticationService::passwordFingerprint($user->password),
            FakeFingerprintSession::$store['pwd_fp'],
        );
    }

    public function test_changed_password_fails_the_check(): void
    {
        $user = $this->makeUser('$2y$hash-new');
        // Fingerprint stamped for the OLD password (reset happened elsewhere).
        FakeFingerprintSession::$store['pwd_fp'] = AuthenticationService::passwordFingerprint('$2y$hash-old');

        $host = new FingerprintCheckHost($user);

        self::assertFalse($host->check());
    }

    public function test_fingerprint_is_a_16_char_hex_digest_derived_from_the_password(): void
    {
        $a = AuthenticationService::passwordFingerprint('hash-a');
        $b = AuthenticationService::passwordFingerprint('hash-b');

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $a);
        self::assertNotSame($a, $b);
    }

    private function makeUser(string $passwordHash): User
    {
        $user = new User();
        $user->id = 1;
        $user->password = $passwordHash;

        return $user;
    }
}

namespace Flute\Core\Services\Concerns\UserService;

use Flute\Tests\Unit\Core\Services\Fixtures\FakeFingerprintSession;

if (!function_exists(__NAMESPACE__ . '\session')) {
    /** Namespace-local stub: the trait test runs without the application container. */
    function session(): FakeFingerprintSession
    {
        return new FakeFingerprintSession();
    }
}

namespace Flute\Core\Modules\Auth\Services;

if (!function_exists(__NAMESPACE__ . '\config')) {
    /** Namespace-local stub: fixed app key so the fingerprint is deterministic in tests. */
    function config(string $key, mixed $default = null): mixed
    {
        return $key === 'app.key' ? 'unit-test-app-key' : $default;
    }
}
