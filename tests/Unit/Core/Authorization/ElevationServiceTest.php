<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization;

use Flute\Core\Authorization\ElevationClass;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Services\TwoFactorService;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ElevationServiceTest extends FluteTestCase
{
    private const PASSWORD = 'correct horse battery staple';

    private const T0 = 1_800_000_000;

    private const IDLE = 900;

    private const CAP = 14400;

    private const MODERATION = 43200;

    private int $now = self::T0;

    /** @var array<string, mixed> */
    private array $session = [];

    /** @var array<string, mixed> */
    private array $config = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = [];
        $this->now = self::T0;
        $this->config = [
            'auth.step_up_enabled' => true,
            'auth.elevation_ttl' => self::IDLE,
            'auth.elevation_max' => self::CAP,
            'auth.elevation_moderation_ttl' => self::MODERATION,
        ];
    }

    public function test_confirm_with_correct_password_opens_window_and_audits(): void
    {
        $audit = $this->createMock(AuditLogService::class);
        $audit
            ->expects(self::once())
            ->method('record')
            ->with('auth.step_up', 'user', 7, self::anything(), self::isInstanceOf(User::class));

        $service = $this->service($this->user(), audit: $audit);

        self::assertTrue($service->confirm(self::PASSWORD, null));
        self::assertTrue($service->isElevated());
        self::assertSame(self::T0, $this->session[ElevationService::PROVED_KEY]);
    }

    public function test_confirm_with_wrong_password_fails_and_leaves_no_window(): void
    {
        $service = $this->service($this->user());

        self::assertFalse($service->confirm('nope', null));
        self::assertFalse($service->isElevated());
        self::assertArrayNotHasKey(ElevationService::PROVED_KEY, $this->session);
    }

    public function test_confirm_with_valid_2fa_code_succeeds_without_password(): void
    {
        $user = $this->user();
        $user->two_factor_secret = 'SECRET';
        $user->two_factor_confirmed_at = new \DateTimeImmutable();

        $twoFactor = $this->createStub(TwoFactorService::class);
        $twoFactor->method('isEnabledForUser')->willReturn(true);
        $twoFactor
            ->method('verifyCode')
            ->willReturnCallback(static fn(User $u, string $code): bool => $code === '123456');

        self::assertTrue($this->service($user, twoFactor: $twoFactor)->confirm(null, '123456'));
        self::assertFalse($this->service($user, twoFactor: $twoFactor)->confirm(null, '000000'));
    }

    public function test_a_factor_set_up_in_this_session_never_opens_the_window(): void
    {
        $twoFactor = $this->createStub(TwoFactorService::class);
        $twoFactor->method('isEnabledForUser')->willReturn(true);
        $twoFactor->method('verifyCode')->willReturn(true);

        $user = $this->user();
        $service = $this->service($user, twoFactor: $twoFactor);
        $this->session[ElevationService::FRESH_FACTOR_KEY] = $user->id;

        self::assertSame('password', $service->method());
        self::assertFalse($service->confirm(null, '123456'));
        self::assertArrayNotHasKey(ElevationService::PROVED_KEY, $this->session);
        self::assertTrue($service->confirm(self::PASSWORD, null), 'the password proved before the factor still does');

        $passwordless = $this->user();
        $passwordless->password = null;
        $this->session = [ElevationService::FRESH_FACTOR_KEY => $passwordless->id];
        self::assertSame('none', $this->service($passwordless, twoFactor: $twoFactor)->method());
    }

    public function test_a_social_sign_in_opens_the_window_only_for_an_account_without_a_password(): void
    {
        $twoFactor = $this->createStub(TwoFactorService::class);
        $twoFactor->method('isEnabledForUser')->willReturn(true);

        $this->service($this->user(), twoFactor: $twoFactor)->grantAfterSocialSignIn();
        self::assertArrayNotHasKey(ElevationService::PROVED_KEY, $this->session);

        $passwordless = $this->user();
        $passwordless->password = null;
        $this->config['auth.step_up_enabled'] = false;
        $service = $this->service($passwordless, twoFactor: $twoFactor);
        $service->rememberSocialSignIn($passwordless->id, true);
        $service->grantAfterSocialSignIn();
        self::assertTrue($service->isElevated(), 'with 2FA enrolled and step-up off too');
        self::assertArrayNotHasKey(ElevationService::SOCIAL_PROOF_KEY, $this->session, 'the proof is spent');
    }

    public function test_a_social_sign_in_through_an_identity_linked_from_a_session_opens_no_window(): void
    {
        $passwordless = $this->user();
        $passwordless->password = null;
        $service = $this->service($passwordless);

        $service->grantAfterSocialSignIn();
        self::assertFalse($service->isElevated(), 'no proof');

        $service->rememberSocialSignIn($passwordless->id + 1, true);
        $service->grantAfterSocialSignIn();
        self::assertFalse($service->isElevated(), 'a proof for another account');

        $service->rememberSocialSignIn($passwordless->id, true);
        $service->rememberSocialSignIn($passwordless->id, false);
        $service->grantAfterSocialSignIn();
        self::assertFalse($service->isElevated(), 'the identity was attached from a signed-in session');
    }

    public function test_confirm_returns_false_when_no_current_user(): void
    {
        self::assertFalse($this->service(null)->confirm(self::PASSWORD, '123456'));
    }

    public function test_a_strict_action_passes_until_the_idle_time_and_not_at_it(): void
    {
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);
        self::assertSame(self::T0 + self::IDLE, $service->elevatedUntil());

        $this->now = self::T0 + self::IDLE - 1;
        self::assertTrue($service->isElevated());

        $this->now = self::T0 + self::IDLE;
        self::assertFalse($service->isElevated());
        self::assertFalse($service->passes());
    }

    public function test_a_passed_strict_check_restarts_the_idle_time(): void
    {
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);

        $this->now = self::T0 + 800;
        $service->requireElevated();
        self::assertSame(self::T0 + 800, $this->session[ElevationService::USED_KEY]);

        $this->now = self::T0 + 800 + self::IDLE - 1;
        self::assertTrue($service->passes(), 'idle counts from the last strict action, not from the proof');

        $this->now += self::IDLE;
        self::assertFalse($service->passes());
    }

    public function test_a_read_or_a_refusal_never_restarts_the_idle_time(): void
    {
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);

        $this->now = self::T0 + 800;
        self::assertTrue($service->isElevated());
        self::assertTrue($service->isElevated(ElevationClass::Moderation));
        self::assertNotNull($service->elevatedUntil());
        self::assertArrayNotHasKey(ElevationService::USED_KEY, $this->session, 'a read is not a use');

        $this->now = self::T0 + self::IDLE;
        self::assertFalse($service->passes());
        self::assertArrayNotHasKey(ElevationService::USED_KEY, $this->session);
        self::assertFalse($service->passes(), 'a refused check does not reopen the window');
    }

    public function test_work_without_a_pause_is_asked_again_at_the_cap(): void
    {
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);

        for ($this->now = self::T0 + 600; $this->now < ( self::T0 + self::CAP ); $this->now += 600) {
            self::assertTrue($service->passes(), 'at +' . ( $this->now - self::T0 ));
        }

        $this->now = self::T0 + self::CAP - 1;
        self::assertTrue($service->passes());
        self::assertSame(self::T0 + self::CAP, $service->elevatedUntil());

        $this->now = self::T0 + self::CAP;
        self::assertFalse($service->passes(), 'a use one second ago does not outlive the proof');

        self::assertTrue($service->confirm(self::PASSWORD, null));
        self::assertTrue($service->passes());
        self::assertSame($this->now, $this->session[ElevationService::PROVED_KEY]);
    }

    public function test_moderation_passes_long_after_a_strict_action_is_refused(): void
    {
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);

        $this->now = self::T0 + self::MODERATION - 1;
        self::assertFalse($service->passes());
        self::assertTrue($service->passes(ElevationClass::Moderation));
        $service->requireElevated(null, ElevationClass::Moderation);
        self::assertArrayNotHasKey(ElevationService::USED_KEY, $this->session);
        self::assertFalse($service->passes(), 'a moderation action does not reopen the strict window');

        $this->now = self::T0 + self::MODERATION;
        self::assertFalse($service->passes(ElevationClass::Moderation));

        $this->expectException(ElevationRequiredException::class);
        $service->requireElevated(null, ElevationClass::Moderation);
    }

    public function test_moderation_inside_the_strict_window_leaves_the_idle_time_alone(): void
    {
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);

        $this->now = self::T0 + 800;
        self::assertTrue($service->passes(ElevationClass::Moderation));

        $this->now = self::T0 + self::IDLE;
        self::assertFalse($service->passes(), 'bans do not keep the strict window open');
    }

    public function test_moderation_of_ones_own_account_is_asked_as_strict(): void
    {
        $user = $this->user();
        $service = $this->service($user);
        $service->confirm(self::PASSWORD, null);
        $this->now = self::T0 + self::IDLE;

        self::assertTrue($service->passes(ElevationClass::Moderation, $user->id + 1), 'another account');
        self::assertFalse($service->passes(ElevationClass::Moderation, $user->id));

        try {
            $service->requireElevated(null, ElevationClass::Moderation, $user->id);
            self::fail('refusal expected');
        } catch (ElevationRequiredException) {
            $service->requireElevated(null, ElevationClass::Moderation, $user->id + 1);
        }

        $this->now = self::T0 + 100;
        self::assertTrue($service->passes(ElevationClass::Moderation, $user->id));
        self::assertSame(self::T0 + 100, $this->session[ElevationService::USED_KEY], 'and counts as a strict use');
    }

    public function test_moderation_time_zero_asks_like_a_strict_action(): void
    {
        $this->config['auth.elevation_moderation_ttl'] = 0;
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);

        $this->now = self::T0 + 800;
        self::assertTrue($service->passes(ElevationClass::Moderation));
        self::assertSame(self::T0 + 800, $this->session[ElevationService::USED_KEY], 'and counts as a strict use');

        $this->now = self::T0 + 800 + self::IDLE;
        self::assertFalse($service->isElevated(ElevationClass::Moderation));
        self::assertFalse($service->passes(ElevationClass::Moderation));
    }

    public function test_whatever_passes_a_strict_check_passes_moderation(): void
    {
        $this->config['auth.elevation_moderation_ttl'] = 600;
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);

        for ($this->now = self::T0 + 700; $this->now < ( self::T0 + self::CAP ); $this->now += 700) {
            self::assertTrue($service->passes());
            self::assertTrue($service->passes(ElevationClass::Moderation), 'at +' . ( $this->now - self::T0 ));
        }

        $this->now = self::T0 + self::CAP;
        self::assertFalse($service->passes(ElevationClass::Moderation), 'held at the cap, not above it');
    }

    /** @return array<string, array{array<string, mixed>, int}> */
    public static function heldTimes(): array
    {
        return [
            'idle below a minute' => [['auth.elevation_ttl' => 5], 60],
            'idle above two hours' => [['auth.elevation_ttl' => 99999, 'auth.elevation_max' => 86400], 7200],
            'idle not a number' => [['auth.elevation_ttl' => 'soon'], 900],
            'cap below idle' => [['auth.elevation_ttl' => 1800, 'auth.elevation_max' => 60], 1800],
            'cap above a day' => [['auth.elevation_ttl' => 7200, 'auth.elevation_max' => 999999], 7200],
            'cap missing' => [['auth.elevation_ttl' => 7200, 'auth.elevation_max' => null], 7200],
        ];
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('heldTimes')]
    public function test_a_time_outside_its_bounds_is_held_to_them(array $config, int $window): void
    {
        $this->config = $config + $this->config;
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);

        self::assertSame(self::T0 + $window, $service->elevatedUntil());
    }

    public function test_the_cap_never_exceeds_a_day_and_moderation_a_week(): void
    {
        $this->config =
            [
                'auth.elevation_ttl' => 7200,
                'auth.elevation_max' => 999999,
                'auth.elevation_moderation_ttl' => 99999999,
            ] + $this->config;
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);

        for ($this->now = self::T0 + 7000; $this->now < ( self::T0 + 86400 ); $this->now += 7000) {
            self::assertTrue($service->passes());
        }
        $this->now = self::T0 + 86400;
        self::assertFalse($service->passes());

        $this->now = self::T0 + 604799;
        self::assertTrue($service->passes(ElevationClass::Moderation));
        $this->now = self::T0 + 604800;
        self::assertFalse($service->passes(ElevationClass::Moderation));
    }

    public function test_a_time_from_the_future_is_no_proof(): void
    {
        $service = $this->service($this->user());
        $this->session[ElevationService::PROVED_KEY] = self::T0 + 600;

        self::assertFalse($service->isElevated());
        self::assertFalse($service->isElevated(ElevationClass::Moderation));
        self::assertNull($service->elevatedUntil());

        $this->session[ElevationService::PROVED_KEY] = self::T0 - self::IDLE;
        $this->session[ElevationService::USED_KEY] = self::T0 + 600;
        self::assertFalse($service->isElevated(), 'nor is a use from the future a use');
    }

    public function test_a_sign_in_that_verified_the_password_opens_the_window(): void
    {
        $service = $this->service($this->user());
        $service->grantAfterSignIn(password: true);

        self::assertTrue($service->passes());
        self::assertSame(self::T0, $this->session[ElevationService::PROVED_KEY]);
    }

    public function test_a_sign_in_that_verified_nothing_opens_no_window(): void
    {
        $service = $this->service($this->user());
        $service->grantAfterSignIn();

        self::assertArrayNotHasKey(ElevationService::PROVED_KEY, $this->session);
        self::assertFalse($service->isElevated(ElevationClass::Moderation));

        $this->service(null)->grantAfterSignIn(password: true, code: true);
        self::assertArrayNotHasKey(ElevationService::PROVED_KEY, $this->session, 'nobody is signed in');
    }

    public function test_with_a_second_factor_only_the_code_opens_the_window_at_sign_in(): void
    {
        $twoFactor = $this->createStub(TwoFactorService::class);
        $twoFactor->method('isEnabledForUser')->willReturn(true);
        $service = $this->service($this->user(), twoFactor: $twoFactor);

        $service->grantAfterSignIn(password: true);
        self::assertArrayNotHasKey(ElevationService::PROVED_KEY, $this->session, 'the password is the first factor');

        $service->grantAfterSignIn(password: true, code: true);
        self::assertTrue($service->passes());
    }

    public function test_a_code_of_a_factor_set_up_in_this_session_opens_no_window_at_sign_in(): void
    {
        $twoFactor = $this->createStub(TwoFactorService::class);
        $twoFactor->method('isEnabledForUser')->willReturn(true);
        $user = $this->user();
        $service = $this->service($user, twoFactor: $twoFactor);
        $this->session[ElevationService::FRESH_FACTOR_KEY] = $user->id;

        $service->grantAfterSignIn(code: true);

        self::assertArrayNotHasKey(ElevationService::PROVED_KEY, $this->session);
    }

    public function test_a_new_proof_forgets_the_last_use(): void
    {
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);
        $this->now = self::T0 + 100;
        $service->passes();

        $this->now = self::T0 + 200;
        $service->grantAfterSignIn(password: true);

        self::assertSame(self::T0 + 200, $this->session[ElevationService::PROVED_KEY]);
        self::assertArrayNotHasKey(ElevationService::USED_KEY, $this->session);
    }

    public function test_with_the_setting_off_both_classes_pass_and_nothing_is_written(): void
    {
        $this->config['auth.step_up_enabled'] = false;
        $service = $this->service($this->user());

        $service->requireElevated();
        $service->requireElevated(null, ElevationClass::Moderation);

        self::assertSame([], $this->session);
    }

    public function test_require_elevated_throws_when_not_elevated(): void
    {
        $this->expectException(ElevationRequiredException::class);
        $this->service($this->user())->requireElevated();
    }

    public function test_require_elevated_carries_the_reason_of_the_refused_action(): void
    {
        try {
            $this->service($this->user())->requireElevated('Mail password');
            self::fail('refusal expected');
        } catch (ElevationRequiredException $e) {
            self::assertSame('Mail password', $e->reason);
        }
    }

    public function test_confirm_is_noop_when_feature_flag_disabled(): void
    {
        // With the flag off, confirm() must neither open a window nor write an 'auth.step_up' audit row.
        $this->config['auth.step_up_enabled'] = false;

        $audit = $this->createMock(AuditLogService::class);
        $audit->expects(self::never())->method('record');

        $service = $this->service($this->user(), audit: $audit);

        self::assertFalse($service->confirm(self::PASSWORD, null));
        self::assertFalse($service->isElevated());
        self::assertArrayNotHasKey(ElevationService::PROVED_KEY, $this->session);
    }

    public function test_require_elevated_is_noop_when_feature_flag_disabled(): void
    {
        $this->config['auth.step_up_enabled'] = false;

        // Not elevated, but the flag is off => must not throw.
        $this->service($this->user())->requireElevated();
        $this->addToAssertionCount(1);
    }

    public function test_clear_closes_window(): void
    {
        $service = $this->service($this->user());
        $service->confirm(self::PASSWORD, null);
        self::assertTrue($service->isElevated());

        $service->passes();
        $service->clear();
        self::assertFalse($service->isElevated());
        self::assertFalse($service->isElevated(ElevationClass::Moderation));
        self::assertSame([], $this->session);
    }

    private function user(): User
    {
        $user = new User();
        $user->id = 7;
        $user->password = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);

        return $user;
    }

    private function service(
        ?User $user,
        ?TwoFactorService $twoFactor = null,
        ?AuditLogService $audit = null,
    ): ElevationService {
        return new ElevationService(
            $twoFactor ?? $this->createStub(TwoFactorService::class),
            $audit ?? $this->createStub(AuditLogService::class),
            fn(string $key, mixed $default): mixed => $this->session[$key] ?? $default,
            function (string $key, mixed $value): void {
                $this->session[$key] = $value;
            },
            function (string $key): void {
                unset($this->session[$key]);
            },
            static fn(): ?User => $user,
            fn(string $key, mixed $default): mixed => $this->config[$key] ?? $default,
            static fn(string $password, string $hash): bool => password_verify($password, $hash),
            fn(): int => $this->now,
        );
    }
}
