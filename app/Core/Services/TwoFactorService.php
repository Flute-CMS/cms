<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Flute\Core\Events\UserTwoFactorChangedEvent;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Resilience\Locks;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use RuntimeException;
use Throwable;

class TwoFactorService
{
    /** Session keys the login surface reads to render its 2FA step. */
    public const PENDING_USER_KEY = '2fa_pending_user_id';

    public const PENDING_TIME_KEY = '2fa_pending_time';

    /** Fingerprint of the password the challenge was reached with; a changed password voids it. */
    public const PENDING_PASSWORD_KEY = '2fa_pending_pwd_fp';

    public const PENDING_SOCIAL_KEY = '2fa_pending_social';

    protected ConfigurationService $config;

    public function __construct(ConfigurationService $config)
    {
        $this->config = $config;
    }

    /**
     * Park an already-identified user on the 2FA step. Used by paths without a password (social login), so they cannot skip the second factor.
     * The challenge renders from these session keys alone, never from client state.
     */
    public function armPendingChallenge(int $userId, bool $fromSocial = false): void
    {
        session()->set(self::PENDING_USER_KEY, $userId);
        session()->set(self::PENDING_TIME_KEY, time());
        session()->set(self::PENDING_SOCIAL_KEY, $fromSocial);
        session()->set(
            self::PENDING_PASSWORD_KEY,
            AuthenticationService::passwordFingerprint((string) User::findByPK($userId)?->password),
        );
    }

    public function isEnabled(): bool
    {
        if (!class_exists(TOTP::class) || !class_exists(Base32::class)) {
            return false;
        }

        return (bool) $this->config->get('auth.two_factor.enabled', false);
    }

    public function isForced(): bool
    {
        if (!class_exists(TOTP::class) || !class_exists(Base32::class)) {
            return false;
        }

        return (bool) $this->config->get('auth.two_factor.force', false);
    }

    /**
     * @return non-empty-string
     */
    public function getIssuer(): string
    {
        foreach ([$this->config->get('auth.two_factor.issuer'), $this->config->get('app.name')] as $issuer) {
            if (is_string($issuer) && $issuer !== '') {
                return $issuer;
            }
        }

        return 'Flute';
    }

    /**
     * @return int<0, 10>
     */
    public function getWindow(): int
    {
        // OTPHP leeway is in SECONDS and must stay below the 30s TOTP period.
        return max(0, min(10, (int) $this->config->get('auth.two_factor.window', 1)));
    }

    public function generateSecretKey(): string
    {
        return Base32::encodeUpper(random_bytes(20));
    }

    public function createTOTP(User $user, ?string $secret = null): TOTP
    {
        $secret ??= $this->decryptSecret($user->two_factor_secret);
        if ($secret === null || $secret === '') {
            throw new RuntimeException('Two-factor secret is missing.');
        }

        return TOTP::createFromSecret($secret)
            ->withLabel($user->login ?: ( $user->email ?: (string) $user->id ))
            ->withIssuer($this->getIssuer());
    }

    public function getQrCodeUri(User $user, string $secret): string
    {
        $totp = $this->createTOTP($user, $secret);

        return $totp->getProvisioningUri();
    }

    public function verifyCode(User $user, string $code): bool
    {
        if (empty($user->two_factor_secret)) {
            if ($user->two_factor_confirmed_at !== null) {
                logs('security')->error('Two-factor code refused: the confirmed secret is missing.', [
                    'user_id' => $user->id,
                ]);
            }

            return false;
        }

        try {
            $totp = $this->createTOTP($user);

            if ($code === '' || !$totp->verify($code, null, $this->getWindow())) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        return $this->consumeCodeOnce($user, $code);
    }

    public function verifyCodeWithSecret(string $secret, string $code): bool
    {
        if ($secret === '' || $code === '') {
            return false;
        }

        try {
            return TOTP::createFromSecret($secret)->verify($code, null, $this->getWindow());
        } catch (Throwable) {
            return false;
        }
    }

    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(bin2hex(random_bytes(4))) . '-' . strtoupper(bin2hex(random_bytes(4)));
        }

        return $codes;
    }

    public function hashRecoveryCodes(array $codes): array
    {
        return array_map(static fn($code) => hash('sha256', $code), $codes);
    }

    public function verifyRecoveryCode(User $user, string $code): bool
    {
        if (empty($user->two_factor_recovery_codes)) {
            return false;
        }

        $codes = json_decode($user->two_factor_recovery_codes, true);

        if (!is_array($codes)) {
            return false;
        }

        $hashedCode = hash('sha256', $code);

        $index = array_search($hashedCode, $codes, true);

        if ($index === false) {
            return false;
        }

        unset($codes[$index]);
        $left = json_encode(array_values($codes), JSON_THROW_ON_ERROR);
        $spent = db()->update(
            'users',
            ['two_factor_recovery_codes' => $left],
            [
                'id' => $user->id,
                'two_factor_recovery_codes' => $user->two_factor_recovery_codes,
            ],
        )->run();
        if ($spent !== 1) {
            return false;
        }

        $user->two_factor_recovery_codes = $left;

        return true;
    }

    public function enableForUser(User $user, string $secret, array $recoveryCodes): void
    {
        $user->two_factor_secret = $this->encryptSecret($secret);
        $user->two_factor_recovery_codes = json_encode($this->hashRecoveryCodes($recoveryCodes), JSON_THROW_ON_ERROR);
        $user->two_factor_confirmed_at = new DateTimeImmutable();

        transaction($user)->run();
        auth()->revokeSignIns($user, keepThisSession: true);
        UserTwoFactorChangedEvent::announce($user, true);
    }

    /** $keepThisSession false also ends the device making the change: an admin's reset ends every sign-in at once. */
    public function disableForUser(User $user, bool $keepThisSession = true): void
    {
        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_confirmed_at = null;

        transaction($user)->run();
        auth()->revokeSignIns($user, keepThisSession: $keepThisSession);
        UserTwoFactorChangedEvent::announce($user, false);
    }

    public function isEnabledForUser(User $user): bool
    {
        return $user->hasTwoFactorEnabled();
    }

    public function needsVerification(User $user): bool
    {
        return $this->isEnabledForUser($user);
    }

    public function needsSetup(User $user): bool
    {
        return $this->isEnabled() && $this->isForced() && !$this->isEnabledForUser($user);
    }

    /**
     * A verified TOTP code is accepted once per validity window, atomically: of two requests racing with one code
     * only one gets it, and a lock store that cannot answer refuses the code.
     */
    private function consumeCodeOnce(User $user, string $code): bool
    {
        $key = 'auth.2fa.used.' . $user->id . '.' . hash('sha256', $code);

        return Locks::once($key, 180) ?? Locks::acquire($key, 180) !== null;
    }

    /**
     * TOTP secrets are encrypted at rest so a DB leak cannot mint codes; older rows hold the raw secret.
     * A secret that cannot be encrypted is not stored at all.
     *
     * @throws \RuntimeException
     */
    private function encryptSecret(#[\SensitiveParameter] string $secret): string
    {
        try {
            return encrypt()->encryptString($secret);
        } catch (Throwable $e) {
            logs('security')->error('Two-factor setup refused: the secret cannot be encrypted: ' . $e->getMessage());

            throw new \RuntimeException('Two-factor secret cannot be encrypted', 0, $e);
        }
    }

    private function decryptSecret(?string $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return $stored;
        }

        try {
            return encrypt()->decryptString($stored);
        } catch (Throwable $e) {
            // Rows written before encryption, or while it failed, hold the raw base32 secret.
            if (preg_match('/^[A-Z2-7]+=*$/', $stored) === 1) {
                return $stored;
            }

            logs('security')->error('Two-factor secret cannot be decrypted: ' . $e->getMessage());

            return null;
        }
    }
}
