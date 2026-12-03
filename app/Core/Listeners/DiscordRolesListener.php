<?php

declare(strict_types = 1);

namespace Flute\Core\Listeners;

use Flute\Core\Database\Entities\UserRole;
use Flute\Core\Events\UserRolesChangedEvent;
use Flute\Core\Services\DiscordService;
use Throwable;

final class DiscordRolesListener
{
    public static function handle(UserRolesChangedEvent $event): void
    {
        $user = $event->user;

        try {
            if (!$user->getSocialNetwork('Discord')) {
                return;
            }

            // From the pivot: the entity's relation may predate the change.
            $roles = [];
            foreach (UserRole::ofUser($user->id) as $row) {
                $roles[] = $row->role;
            }

            app(DiscordService::class)->linkRoles($user, $roles);
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
