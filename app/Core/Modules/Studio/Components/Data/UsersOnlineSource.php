<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Flute\Core\Database\Entities\User;

/** Members seen on the site in the last 10 minutes (the window of User::isOnline()), most recent first. */
final class UsersOnlineSource implements ComponentSource
{
    public const WINDOW = '-10 minutes';

    public function key(): string
    {
        return 'users_online';
    }

    public function label(): string
    {
        return 'Members online';
    }

    public function description(): string
    {
        return 'site members online now (seen in the last 10 minutes), most recent first: name, avatar, profile link';
    }

    public function params(): array
    {
        return [];
    }

    public function fields(): array
    {
        return ['name', 'avatar', 'link'];
    }

    public function rows(array $params, int $limit): array
    {
        return array_map(
            static fn(User $user): array => PurchasesRecentSource::person($user),
            UsersNewSource::people('last_logged', $limit, new \DateTimeImmutable(self::WINDOW)),
        );
    }
}
