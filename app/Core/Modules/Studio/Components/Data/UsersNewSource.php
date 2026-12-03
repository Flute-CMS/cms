<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Flute\Core\Database\Entities\User;

/**
 * Newest registered members: name, avatar, profile link, registration date.
 * Hidden, temporary and currently banned users are skipped; never an email or a login.
 */
final class UsersNewSource implements ComponentSource
{
    public function key(): string
    {
        return 'users_new';
    }

    public function label(): string
    {
        return 'New members';
    }

    public function description(): string
    {
        return 'newest registered members, newest first: name, avatar, profile link, registration date';
    }

    public function params(): array
    {
        return [];
    }

    public function fields(): array
    {
        return ['name', 'avatar', 'link', 'date', 'datetime'];
    }

    public function rows(array $params, int $limit): array
    {
        return array_map(
            static fn(User $user): array => (
                PurchasesRecentSource::person($user)
                + [
                    'date' => $user->createdAt->format('d.m.Y'),
                    'datetime' => $user->createdAt->format(DATE_ATOM),
                ]
            ),
            self::people('createdAt', $limit),
        );
    }

    /**
     * Publicly listable users, newest by `$order` first; `$since` keeps only later values of that column.
     *
     * @param non-empty-string $order
     * @return list<User>
     */
    public static function people(string $order, int $limit, ?\DateTimeImmutable $since = null): array
    {
        $query = User::query()
            ->where('hidden', false)
            ->where('isTemporary', false)
            ->orderBy($order, 'DESC')
            ->limit($limit * 2)
            ->load('blocksReceived');

        if ($since !== null) {
            $query->where($order, '>=', $since);
        }

        return self::listable($query->fetchAll(), $limit);
    }

    /**
     * @param iterable<mixed> $users
     * @return list<User>
     */
    public static function listable(iterable $users, int $limit): array
    {
        $out = [];

        foreach ($users as $user) {
            if (
                count($out) < $limit
                && $user instanceof User
                && PurchasesRecentSource::listed($user)
                && !$user->isBlocked()
            ) {
                $out[] = $user;
            }
        }

        return $out;
    }
}
