<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Events;

use DateTimeImmutable;

/** Dispatched after the restriction is stored. */
final class WriteRestrictionApplied
{
    public const NAME = 'flute.moderation.restricted';

    public function __construct(
        public readonly int $restrictionId,
        public readonly int $userId,
        public readonly string $scope,
        public readonly string $kind,
        public readonly ?DateTimeImmutable $until,
        public readonly ?string $origin,
        public readonly ?int $moderatorId,
    ) {
    }
}
