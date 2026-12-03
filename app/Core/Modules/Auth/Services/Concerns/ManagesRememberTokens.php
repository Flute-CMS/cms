<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use DateTimeImmutable;
use Flute\Core\Database\Entities\RememberToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Modules\Auth\Services\AccessVersion;
use Flute\Core\Modules\Auth\Services\SessionDeviceService;
use Throwable;

/** Issuing the remember cookie; the host provides $config, $request, $cookie and generateRandomToken(). */
trait ManagesRememberTokens
{
    /**
     * @param User $user The authenticated user.
     * @param UserDevice $device The user's device.
     * @throws Throwable
     * @return string|null The remember token.
     */
    public function rememberUser(User $user, UserDevice $device, bool $mfaPassed = false): ?string
    {
        if (!$this->config->get('auth.remember_me')) {
            return null;
        }

        $rememberToken = $this->generateRandomToken();

        AccessVersion::guard($user, function () use ($user, $device, $mfaPassed, $rememberToken): void {
            $existingTokens = RememberToken::findAll([
                'user_id' => $user->id,
                'userDevice_id' => $device->id,
                'userDevice.ip' => $this->request->getClientIp(),
            ]);

            foreach ($existingTokens as $token) {
                transaction($token, 'delete')->run();
            }

            $tokenEntity = new RememberToken();
            $tokenEntity->user = $user;
            $tokenEntity->userDevice = $device;
            $tokenEntity->token = hash('sha256', $rememberToken);
            $tokenEntity->mfa_passed = $mfaPassed;
            $tokenEntity->lastUsedAt = new DateTimeImmutable();

            transaction($tokenEntity)->run();
        });

        $this->cookie->set(
            name: 'remember_token',
            value: $rememberToken,
            expire: (int) $this->config->get('auth.remember_me_duration') ?: 2592000,
            httpOnly: true,
            sameSite: 'Strict',
        );

        return $rememberToken;
    }

    /**
     * @param User $user The user to remember.
     * @throws Throwable
     * @return string|null The remember token.
     */
    public function createRememberToken(User $user, bool $mfaPassed = false): ?string
    {
        // Same row the session is bound to, looked up per user (a bare UA+IP match could
        // pick another account's device behind the same NAT).
        $userDevice = app(SessionDeviceService::class)->bindCurrentSession($user);

        if ($userDevice === null) {
            return null;
        }

        return $this->rememberUser($user, $userDevice, $mfaPassed);
    }
}
