<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use Carbon\Carbon;
use Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnUpdate;
use DateTime;
use Flute\Core\Database\Entities\PasswordResetToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\PasswordResetTokenExpiredException;
use Flute\Core\Exceptions\PasswordResetTokenNotFoundException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Modules\Auth\Events\PasswordResetRequestedEvent;
use Throwable;

/**
 * Password-reset token lifecycle; the host class provides config, throttle(), throttleSubject(), generateRandomToken() and getUserRepository().
 */
trait ManagesPasswordResets
{
    private const PASSWORD_RESET = 'password-reset';

    /**
     * @param string $loginOrEmail The user's login or email.
     * @throws UserNotFoundException
     * @throws TooManyRequestsException
     * @throws Throwable
     * @return PasswordResetToken The created password reset token.
     */
    public function createPasswordResetToken(string $loginOrEmail): PasswordResetToken
    {
        $this->throttle('reset_password', 3, 60, 1);
        $this->throttleSubject('reset_password_account', $loginOrEmail, 3, 3600);

        $user = $this->getUserRepository()->getByEmailOrLogin($loginOrEmail);

        if ($user === null) {
            throw new UserNotFoundException();
        }

        $passwordResetToken = $this->issuePasswordResetToken($user);

        events()->dispatch(
            new PasswordResetRequestedEvent($user, $passwordResetToken),
            PasswordResetRequestedEvent::NAME,
        );

        return $passwordResetToken;
    }

    /** ORM hook of `User`: every writer of the stored e-mail ends the links mailed to the old one. */
    public static function forgetResetLinksOnEmailChange(OnUpdate $event): void
    {
        $id = $event->entity->id ?? null;
        if (is_int($id) && array_key_exists('email', $event->state->getChanges())) {
            db()->delete('password_reset_tokens', ['user_id' => $id])->run();
        }
    }

    /**
     * A 24-hour link for the account's current address; it stops working once that address changes.
     *
     * @throws Throwable
     */
    public function issuePasswordResetToken(User $user): PasswordResetToken
    {
        $secret = $this->generateRandomToken();
        $rawToken = $secret . self::binding($secret, self::PASSWORD_RESET, (string) $user->email);

        $passwordResetToken = new PasswordResetToken();
        $passwordResetToken->user = $user;
        $passwordResetToken->token = hash('sha256', $rawToken);
        $passwordResetToken->expiry = Carbon::now()->addHours(24)->toDateTimeImmutable();

        transaction($passwordResetToken)->run();

        $passwordResetToken->rawToken = $rawToken;

        return $passwordResetToken;
    }

    /**
     * Unknown, or mailed to an address the account no longer has. A password change deletes the links instead.
     *
     * @param string $token The password reset token.
     * @throws PasswordResetTokenNotFoundException
     * @return PasswordResetToken The password reset token.
     */
    public function checkPasswordResetToken(string $token): PasswordResetToken
    {
        // Tokens are stored as sha256 at rest; a raw-value fallback would let a
        // leaked DB hash be replayed as the token itself, so pre-hash rows
        // (≤24h lifetime) are intentionally NOT honoured.
        $passwordResetToken = PasswordResetToken::query()
            ->where(['token' => hash('sha256', $token)])
            ->load(['user', 'user.roles'])
            ->fetchOne();

        if ($passwordResetToken === null) {
            throw new PasswordResetTokenNotFoundException();
        }

        if (!self::isBoundTo($token, self::PASSWORD_RESET, (string) $passwordResetToken->user->email)) {
            transaction($passwordResetToken, 'delete')->run();

            throw new PasswordResetTokenNotFoundException();
        }

        return $passwordResetToken;
    }

    /**
     * @param string $token The password reset token.
     * @param string $newPassword The new password.
     * @throws PasswordResetTokenNotFoundException
     * @throws PasswordResetTokenExpiredException
     * @throws Throwable
     */
    public function resetPassword(
        #[\SensitiveParameter]
        string $token,
        #[\SensitiveParameter]
        string $newPassword,
    ): void {
        $passwordResetToken = $this->checkPasswordResetToken($token);

        if ($passwordResetToken->expiry < new DateTime()) {
            throw new PasswordResetTokenExpiredException();
        }

        $user = $passwordResetToken->user;
        $user->setPassword($newPassword);
        transaction($user)->run();

        // Every outstanding reset link and remember cookie dies with the old password.
        auth()->revokeSignIns($user);

        if (function_exists('notify')) {
            notify('core.password_changed', $user, [
                'time' => date('d.m.Y H:i'),
            ]);
        }
    }
}
