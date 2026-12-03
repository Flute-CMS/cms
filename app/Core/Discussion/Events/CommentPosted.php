<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Events;

/** A comment was stored; it may still wait for approval. */
final class CommentPosted
{
    public const NAME = 'flute.discussion.comment_posted';

    public function __construct(
        public readonly int $commentId,
        public readonly string $subjectType,
        public readonly string $subjectId,
        public readonly ?int $authorId,
        public readonly ?int $parentId,
        public readonly string $status,
    ) {
    }
}
