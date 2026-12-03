<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Contracts;

use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentAccess;
use Flute\Core\Moderation\Values\SubjectSnapshot;

/**
 * One kind of object visitors may comment on, registered in CommentableRegistry, which supplies the thread, form, notifications and moderation.
 */
interface CommentableSubject
{
    /** The write scope of the thread: a restriction in it (or in `*`) closes the form for that user. */
    public function scope(): string;

    /**
     * The only place that decides who sees and who writes; a guest comes as null.
     * `Read` for a signed-in viewer means the discussion is closed; `Moderate` is for whoever
     * may hide and delete in this very thread (rank still binds them unless they own the object, HasOwner).
     */
    public function access(?User $viewer, string $subjectId): CommentAccess;

    /** Title, link and owner of the object, for notifications and queues; null = the object is gone. */
    public function snapshot(string $subjectId): ?SubjectSnapshot;

    /** True: a new comment waits for approval and is seen only by its author and moderators. */
    public function premoderated(string $subjectId): bool;
}
