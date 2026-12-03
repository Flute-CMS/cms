<?php

declare(strict_types = 1);

namespace Flute\Core\Services {
    require_once dirname(__DIR__, 3) . '/Support/services_config_stub.php';
}

namespace Flute\Tests\Unit\Core\Security {
    use Flute\Core\Services\CsrfTokenService;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Core\Services\Fixtures\SessionServiceTestRuntime;
    use Symfony\Component\Security\Csrf\CsrfToken;
    use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

    final class CsrfTokenServiceTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            SessionServiceTestRuntime::reset();
        }

        protected function tearDown(): void
        {
            SessionServiceTestRuntime::reset();
        }

        public function test_stateful_token_is_read_from_symfony_token_manager(): void
        {
            SessionServiceTestRuntime::$request = FluteRequest::create(
                'https://cms.test',
                'GET',
                [],
                ['flute_session' => 'existing'],
            );
            $manager = new RecordingTokenManager('stateful-token');
            $service = new CsrfTokenService($manager);

            self::assertSame('stateful-token', $service->getToken('checkout'));
            self::assertSame('checkout', $manager->lastTokenId);
        }

        public function test_stateful_validation_uses_default_token_id(): void
        {
            $manager = new RecordingTokenManager('token');
            $service = new CsrfTokenService($manager);

            self::assertTrue($service->validateToken('valid-token', false));
            self::assertSame('flute_csrf', $manager->validatedToken?->getId());
            self::assertSame('valid-token', $manager->validatedToken?->getValue());
        }

        public function test_stateful_refresh_removes_the_configured_token_id(): void
        {
            $manager = new RecordingTokenManager('token');
            $service = new CsrfTokenService($manager);

            $service->refreshToken('profile');

            self::assertSame('profile', $manager->removedTokenId);
        }

        public function test_malformed_stateless_tokens_are_rejected_before_stateful_validation(): void
        {
            $manager = new RecordingTokenManager('token');
            $service = new CsrfTokenService($manager);

            self::assertFalse($service->validateToken('stateless:not-enough-parts'));
            self::assertNull($manager->validatedToken);
        }

        public function test_valid_stateless_token_is_accepted_without_stateful_validation(): void
        {
            $manager = new RecordingTokenManager('token');
            $service = new CsrfTokenService($manager);
            $token = self::statelessToken(time() + 60, 'abcdef123456abcdef123456');

            self::assertTrue($service->validateToken($token));
            self::assertNull($manager->validatedToken);
        }

        public function test_tampered_and_expired_stateless_tokens_are_rejected(): void
        {
            $manager = new RecordingTokenManager('token');
            $service = new CsrfTokenService($manager);

            self::assertFalse($service->validateToken(self::statelessToken(time() - 1, 'abcdef123456abcdef123456')));
            self::assertFalse($service->validateToken(self::statelessToken(
                time() + 60,
                'abcdef123456abcdef123456',
                'bad' . str_repeat('0', 61),
            )));
            self::assertNull($manager->validatedToken);
        }

        private static function statelessToken(int $expires, string $nonce, ?string $mac = null): string
        {
            $mac ??= hash_hmac('sha256', $expires . '|' . $nonce, 'unit-test-secret');

            return "stateless:{$expires}:{$nonce}:{$mac}";
        }
    }

    final class RecordingTokenManager implements CsrfTokenManagerInterface
    {
        public ?string $lastTokenId = null;

        public ?string $removedTokenId = null;

        public ?CsrfToken $validatedToken = null;

        public function __construct(
            private string $tokenValue,
        ) {
        }

        public function getToken(string $tokenId): CsrfToken
        {
            $this->lastTokenId = $tokenId;

            return new CsrfToken($tokenId, $this->tokenValue);
        }

        public function refreshToken(string $tokenId): CsrfToken
        {
            $this->removedTokenId = $tokenId;

            return new CsrfToken($tokenId, $this->tokenValue);
        }

        public function removeToken(string $tokenId): ?string
        {
            $this->removedTokenId = $tokenId;

            return $this->tokenValue;
        }

        public function isTokenValid(CsrfToken $token): bool
        {
            $this->validatedToken = $token;

            return $token->getValue() === 'valid-token';
        }
    }
}
