<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Database\Entities\User;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Services\TwoFactorService;
use Flute\Tests\Support\FluteTestCase;
use OTPHP\TOTP;

final class TwoFactorServiceTest extends FluteTestCase
{
    public function test_malformed_secret_fails_closed_instead_of_throwing(): void
    {
        $service = $this->service();
        $user = new User();
        $user->id = 1;
        $user->two_factor_secret = 'not-base32';

        self::assertFalse($service->verifyCode($user, '123456'));
        self::assertFalse($service->verifyCodeWithSecret('not-base32', '123456'));
    }

    public function test_valid_secret_accepts_current_code_and_rejects_expired_code(): void
    {
        $service = $this->service(['auth.two_factor.window' => 0]);
        $secret = $service->generateSecretKey();
        $totp = TOTP::create($secret);

        self::assertTrue($service->verifyCodeWithSecret($secret, $totp->now()));
        self::assertFalse($service->verifyCodeWithSecret($secret, $totp->at(time() - 60)));
    }

    public function test_malformed_window_config_is_clamped_to_safe_bounds(): void
    {
        self::assertSame(0, $this->service(['auth.two_factor.window' => -50])->getWindow());
        self::assertSame(10, $this->service(['auth.two_factor.window' => 500])->getWindow());
    }

    private function service(array $config = []): TwoFactorService
    {
        $configuration = $this->createStub(ConfigurationService::class);
        $configuration
            ->method('get')
            ->willReturnCallback(static fn(string $key, mixed $default = null): mixed => $config[$key] ?? $default);

        return new TwoFactorService($configuration);
    }
}
