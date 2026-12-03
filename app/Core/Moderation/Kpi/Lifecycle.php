<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Flute\Core\Events\UserRolesChangedEvent;
use Flute\Core\Players\Events\PlayerMerged;
use Throwable;

/** Keeps the module's records true to the core's accounts and players. */
final class Lifecycle
{
    public static function listen(): void
    {
        // Inside the merge transaction: a failure here rolls the merge back, as the core asks.
        events()->addListener(PlayerMerged::NAME, static function (PlayerMerged $e): void {
            db()->update('staff_period_rows', ['player_id' => $e->winnerId], ['player_id' => $e->loserId])->run();
            Live::forget();
        });
        // Roles are committed already: a failure is written down, never thrown back.
        events()->addListener(UserRolesChangedEvent::NAME, static function (UserRolesChangedEvent $e): void {
            try {
                $roster = app(Roster::class);
                $roster->forget();
                $roster->track($e->user, $e->added, $e->removed);
                Live::forget();
            } catch (Throwable $error) {
                logs()->error('Staff numbers: staff membership not tracked: ' . $error->getMessage(), [
                    'exception' => $error,
                ]);
            }
        });
    }
}
