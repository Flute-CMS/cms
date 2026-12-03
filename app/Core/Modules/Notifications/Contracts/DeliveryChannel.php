<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Contracts;

use Flute\Core\Database\Entities\User;

/**
 * One more way a notification reaches a user (push, a messenger's direct message), registered in NotificationChannels.
 */
interface DeliveryChannel
{
    /** Stable id stored in templates and user settings: lowercase letters, digits, `_`. */
    public function key(): string;

    /** Translation key of the channel's name. */
    public function label(): string;

    /** Whether this user can be reached right now (subscribed, account linked). No network. */
    public function available(User $user): bool;

    /** @param ?string $url where the notification leads: http(s) or site-relative, already checked */
    public function send(User $user, string $title, string $body, ?string $url): void;
}
