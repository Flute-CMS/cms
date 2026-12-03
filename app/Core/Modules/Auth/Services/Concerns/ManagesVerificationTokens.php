<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use Carbon\Carbon;
use DateTime;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\VerificationToken;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Modules\Auth\Events\UserVerifiedEvent;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * Email-verification token lifecycle; the host provides config(), generateRandomToken() and the global events()/transaction() helpers.
 */
trait ManagesVerificationTokens
{
    private const SIGN_UP = 'sign-up';

    private const EMAIL_CHANGE = 'email-change';

    private const BINDING_LENGTH = 32;

    /**
     * @param string $token The verification token.
     * @throws AccountNotVerifiedException
     * @throws \Nette\Schema\ValidationException
     * @throws \Flute\Core\Exceptions\PasswordResetTokenNotFoundException
     * @throws Throwable
     * @return User The verified user.
     */
    public function verifyUser(string $token): User
    {
        if (!$this->config->get('auth.registration.confirm_email')) {
            throw new AccountNotVerifiedException('Email confirmation is not required.');
        }

        $verificationToken = VerificationToken::query()
            ->where(['token' => hash('sha256', $token)])
            ->load(['user', 'user.roles'])
            ->fetchOne();

        if ($verificationToken === null || $verificationToken->expiresAt < new DateTime()) {
            throw new AccountNotVerifiedException('Invalid or expired verification token.');
        }

        $user = $verificationToken->user;

        if (
            $user->verified
            || !empty($user->pendingEmail)
            || !self::isBoundTo($token, self::SIGN_UP, (string) $user->email)
        ) {
            throw new AccountNotVerifiedException('Not a registration confirmation token.');
        }

        $user->verified = true;

        transaction($user)->run();
        transaction($verificationToken, 'delete')->run();

        events()->dispatch(new UserVerifiedEvent($user), UserVerifiedEvent::NAME);

        return $user;
    }

    /**
     * Applies the pending address the link was mailed to and marks it confirmed.
     *
     * @throws AccountNotVerifiedException
     * @throws Throwable
     */
    public function confirmEmailChange(string $token): User
    {
        $verificationToken = VerificationToken::query()
            ->where(['token' => hash('sha256', $token)])
            ->load(['user'])
            ->fetchOne();

        if ($verificationToken === null || $verificationToken->expiresAt < new DateTime()) {
            throw new AccountNotVerifiedException('Invalid or expired verification token.');
        }

        $user = $verificationToken->user;

        if (empty($user->pendingEmail) || !self::isBoundTo($token, self::EMAIL_CHANGE, $user->pendingEmail)) {
            transaction($verificationToken, 'delete')->run();

            throw new AccountNotVerifiedException('Not a confirmation of the pending address.');
        }

        $user->email = $user->pendingEmail;
        $user->pendingEmail = null;
        $user->verified = true;

        transaction($user)->run();
        transaction($verificationToken, 'delete')->run();

        return $user;
    }

    /**
     * A sign-up link for the account address, or, with $newEmail, a link confirming that pending address.
     *
     * @throws AccountNotVerifiedException when there is no address to confirm, or a sign-up link is asked for while a change waits
     * @throws Throwable
     */
    public function createVerificationToken(User $user, ?string $newEmail = null): VerificationToken
    {
        $address = $newEmail ?? $user->email;

        if ($address === null || $address === '' || $newEmail === null && !empty($user->pendingEmail)) {
            throw new AccountNotVerifiedException('No address to confirm.');
        }

        $existingVerificationToken = VerificationToken::query()
            ->where(['user_id' => $user->id])
            ->orderBy(['expiresAt' => 'DESC'])
            ->fetchOne();

        if ($existingVerificationToken) {
            // Tokens live 24h, so expiresAt-24h is the issue time. Only a short
            // anti-spam cooldown blocks re-issue — a user who never received
            // the first email must be able to get a fresh one, not wait a day.
            $issuedAt = ElapsedTime::shift($existingVerificationToken->expiresAt, -86400);

            if (
                $existingVerificationToken->expiresAt > new DateTime()
                && ElapsedTime::shift($issuedAt, 120) > new DateTime()
            ) {
                throw new AccountNotVerifiedException('Verification token was just issued.');
            }

            transaction($existingVerificationToken, 'delete')->run();
        }

        $secret = $this->generateRandomToken();
        $verificationTokenValue =
            $secret . self::binding($secret, $newEmail === null ? self::SIGN_UP : self::EMAIL_CHANGE, $address);

        $expiresAt = Carbon::now()->addHours(24);

        $verificationToken = new VerificationToken();
        $verificationToken->user = $user;
        $verificationToken->token = hash('sha256', $verificationTokenValue);
        $verificationToken->expiresAt = $expiresAt->toDateTimeImmutable();

        transaction($verificationToken)->run();

        $verificationToken->rawToken = $verificationTokenValue;

        return $verificationToken;
    }

    /**
     * The purpose and address travel inside the link, after the secret: the stored hash covers the whole link,
     * so neither can be swapped without the link being unknown.
     */
    private static function binding(#[\SensitiveParameter] string $secret, string $purpose, string $address): string
    {
        return substr(hash('sha256', $purpose . "\n" . $address . "\n" . $secret), 0, self::BINDING_LENGTH);
    }

    private static function isBoundTo(string $token, string $purpose, string $address): bool
    {
        if (strlen($token) <= self::BINDING_LENGTH) {
            return false;
        }

        $secret = substr($token, 0, -self::BINDING_LENGTH);

        return hash_equals(self::binding($secret, $purpose, $address), substr($token, -self::BINDING_LENGTH));
    }
}
