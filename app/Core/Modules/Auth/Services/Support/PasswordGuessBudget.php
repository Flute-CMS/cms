<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Support;

use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Exceptions\TooManyRequestsException;

/**
 * Wrong passwords an account may take: each network gets its own budget, and networks the account never signed in
 * from share one more on top, so guessing from many addresses stops while nobody elsewhere can lock the owner out.
 * A network that sprays one try at many names spends a budget of its own; past it only an account that already
 * signed in from that network gets in, and only with its right password.
 */
final class PasswordGuessBudget
{
    private const PER_NETWORK = 10;

    private const PER_ACCOUNT = 20;

    private const PER_NETWORK_TOTAL = 60;

    private const WINDOW = 3600;

    /**
     * The network's spray refusal comes back instead of being thrown, so it can be given after the password check:
     * thrown up front, it would tell a neighbour which accounts signed in from this network.
     *
     * @throws TooManyRequestsException
     */
    public function check(string $login, ?User $user, string $ip): ?TooManyRequestsException
    {
        foreach ($this->buckets($login, $user, $ip) as [$criteria, $max]) {
            throttler()->throttle($criteria, $max, self::WINDOW, 1, simulated: true);
        }

        try {
            throttler()->throttle(self::networkTotal($ip), self::PER_NETWORK_TOTAL, self::WINDOW, 1, simulated: true);
        } catch (TooManyRequestsException $spent) {
            return $spent;
        }

        return null;
    }

    public function spend(string $login, ?User $user, string $ip): void
    {
        $buckets = $this->buckets($login, $user, $ip);
        $buckets[] = [self::networkTotal($ip), self::PER_NETWORK_TOTAL];

        foreach ($buckets as [$criteria, $max]) {
            try {
                throttler()->throttle($criteria, $max, self::WINDOW, 1);
            } catch (TooManyRequestsException) {
                // @mago-expect lint:no-empty-catch-clause — a spent budget stays spent; the wrong password is the answer.
            }
        }
    }

    public static function network(string $ip): string
    {
        if (
            str_starts_with(strtolower($ip), '::ffff:')
            && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        ) {
            $ip = substr($ip, 7);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return implode('.', array_slice(explode('.', $ip), 0, 3));
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return bin2hex(substr((string) inet_pton($ip), 0, 8));
        }

        return $ip;
    }

    /** @return list<array{0: array<string, string>, 1: int}> */
    private function buckets(string $login, ?User $user, string $ip): array
    {
        $account = hash('sha256', mb_strtolower(trim($login)));
        $network = self::network($ip);
        $buckets = [[['action' => 'login_failures_net', 'subject' => $account, 'net' => $network], self::PER_NETWORK]];

        if (!$user instanceof User || !self::signedInFrom($user->id, $network)) {
            $buckets[] = [['action' => 'login_failures_account', 'subject' => $account], self::PER_ACCOUNT];
        }

        return $buckets;
    }

    /** @return array<string, string> */
    private static function networkTotal(string $ip): array
    {
        return ['action' => 'login_failures_net_total', 'net' => self::network($ip)];
    }

    public static function signedInFrom(int $userId, string $network): bool
    {
        foreach (UserDevice::query()->where('user_id', $userId)->fetchAll() as $device) {
            if (self::network($device->ip) === $network) {
                return true;
            }
        }

        return false;
    }
}
