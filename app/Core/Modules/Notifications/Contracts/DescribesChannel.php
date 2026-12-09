<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Contracts;

/**
 * A channel that explains itself in one line next to its switch in the admin's and each user's notification settings.
 */
interface DescribesChannel
{
    /** Translation key of the line. */
    public function description(): string;
}
