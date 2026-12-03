<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Events;

/**
 * Dispatched after a restriction was lifted by hand or by its origin; one that simply ran
 * out fires nothing. Whoever issued it through `origin` hears of the lift here.
 */
final class WriteRestrictionLifted
{
    public const NAME = 'flute.moderation.restriction_lifted';

    public function __construct(
        public readonly int $restrictionId,
        public readonly int $userId,
        public readonly string $scope,
        public readonly ?string $origin,
        public readonly ?int $moderatorId,
    ) {
    }
}
