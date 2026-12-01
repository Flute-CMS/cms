<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Support;

use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Services\ThrottlerService;

/**
 * Checks the password of a signed-in account. Every check is counted against its source (a session, or the account's API tokens together),
 * and checks from networks the account never signed in from share one more budget, so a stolen session cannot guess
 * at length nor lock the owner out on their own devices.
 */
final class CurrentPasswordGuard
{
    private const PER_SOURCE = 10;

    private const SOURCE_WINDOW = 900;

    private const UNKNOWN_NETWORKS = 20;

    private const UNKNOWN_NETWORKS_WINDOW = 3600;

    public function __construct(
        private readonly ThrottlerService $throttler,
    ) {
    }

    /** @throws TooManyRequestsException */
    public function verify(
        int $userId,
        ?string $passwordHash,
        #[\SensitiveParameter]
        string $password,
        string $source,
        string $ip,
    ): bool {
        $this->spend($userId, $source, $ip);

        return $passwordHash !== null && $passwordHash !== '' && password_verify($password, $passwordHash);
    }

    /** @throws TooManyRequestsException */
    public function spend(int $userId, string $source, string $ip): void
    {
        $this->throttler->throttle(
            ['action' => 'current_password', 'user' => (string) $userId, 'source' => $source],
            self::PER_SOURCE,
            self::SOURCE_WINDOW,
            1,
        );

        if (!PasswordGuessBudget::signedInFrom($userId, PasswordGuessBudget::network($ip))) {
            $this->throttler->throttle(
                ['action' => 'current_password_elsewhere', 'user' => (string) $userId],
                self::UNKNOWN_NETWORKS,
                self::UNKNOWN_NETWORKS_WINDOW,
                1,
            );
        }
    }

    public static function sessionSource(string $sessionId): string
    {
        return 'session:' . $sessionId;
    }

    /** One source for all API tokens of the account: a token may mint or refresh others without the password. */
    public static function tokenSource(): string
    {
        return 'tokens';
    }
}
