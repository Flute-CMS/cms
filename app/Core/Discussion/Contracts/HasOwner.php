<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Contracts;

/**
 * A CommentableSubject whose objects belong to someone. Its owner, while the subject grants them `Moderate`,
 * takes down any comment under the object except an `admin.boss` holder's; everyone else moderates by rank.
 */
interface HasOwner
{
    /** The owner's user id; null = this object has no owner. */
    public function ownerId(string $subjectId): ?int;
}
