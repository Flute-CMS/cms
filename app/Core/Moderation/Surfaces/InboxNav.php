<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Surfaces;

use Flute\Core\Moderation\Inbox;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Contracts\AdminNavProvider;
use Flute\Core\Players\Values\NavContribution;

/** The inbox entry of the admin sidebar: there only while the viewer has a queue to work. */
final class InboxNav implements AdminNavProvider
{
    public const KEY = 'inbox';

    public function __construct(
        private readonly Inbox $inbox,
    ) {
    }

    public function navItems(): array
    {
        if ($this->inbox->sources(Actor::fromUser(user()->getCurrentUser())) === []) {
            return [];
        }

        return [
            new NavContribution(
                'community',
                self::KEY,
                'admin-inbox.title',
                'sl.linear.inbox',
                '/admin/inbox',
                'admin',
                5,
            ),
        ];
    }
}
