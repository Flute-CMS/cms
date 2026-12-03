<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Events;

/** A comment left the thread; `by` is author, moderator or purge, `kind` is deleted or hidden. */
final class CommentRemoved
{
    public const NAME = 'flute.discussion.comment_removed';

    public function __construct(
        public readonly int $commentId,
        public readonly string $subjectType,
        public readonly string $subjectId,
        public readonly ?int $authorId,
        public readonly string $by,
        public readonly string $kind,
    ) {
    }
}
