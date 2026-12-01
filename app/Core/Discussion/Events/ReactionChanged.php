<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Events;

/** A user set or took back a reaction. */
final class ReactionChanged
{
    public const NAME = 'flute.discussion.reaction_changed';

    public function __construct(
        public readonly string $subjectType,
        public readonly string $subjectId,
        public readonly int $userId,
        public readonly string $key,
        public readonly bool $added,
    ) {
    }
}
