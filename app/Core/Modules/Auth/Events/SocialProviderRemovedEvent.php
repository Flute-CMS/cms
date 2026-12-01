<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Events;

use Flute\Core\Database\Entities\User;

/** A user unlinked a social account; the link is already deleted. */
final class SocialProviderRemovedEvent
{
    public const NAME = 'flute.social_provider_removed';

    /** @param string $provider the network's key (`Discord`, `Steam`, …) */
    public function __construct(
        public readonly User $user,
        public readonly string $provider,
        public readonly string $externalId,
    ) {
    }
}
