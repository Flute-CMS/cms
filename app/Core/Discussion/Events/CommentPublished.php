<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Events;

/** A comment became visible to everyone: posted without premoderation, or approved. */
final class CommentPublished
{
    public const NAME = 'flute.discussion.comment_published';

    public function __construct(
        public readonly int $commentId,
        public readonly string $subjectType,
        public readonly string $subjectId,
        public readonly ?int $authorId,
        public readonly ?int $parentId,
    ) {
    }
}
