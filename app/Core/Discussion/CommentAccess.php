<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion;

/** What a viewer may do in the thread of one object; each level includes the ones before it. */
enum CommentAccess: string
{
    case None = 'none';
    case Read = 'read';
    case Write = 'write';
    case Moderate = 'moderate';

    public function allows(self $needed): bool
    {
        return $this->rank() >= $needed->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::None => 0,
            self::Read => 1,
            self::Write => 2,
            self::Moderate => 3,
        };
    }
}
