<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Discussion;

use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentAccess;
use Flute\Core\Discussion\Contracts\CommentableSubject;
use Flute\Core\Discussion\Contracts\CommentNoticeInterface;
use Flute\Core\Discussion\Contracts\ExplainsClosure;
use Flute\Core\Discussion\Contracts\HasOwner;
use Flute\Core\Moderation\Values\SubjectSnapshot;

/** A commentable kind the way a module would declare one: objects live in memory. */
final class FakeCommentable implements CommentableSubject, CommentNoticeInterface, ExplainsClosure, HasOwner
{
    /** @var array<string, string> object id => why it is closed */
    public array $reasons = [];

    /** @var array<string, bool> object id => comments wait for approval */
    public array $premoderated = [];

    /** @var array<string, bool> object id => closed: signed-in visitors only read */
    public array $closed = [];

    /** @var array<int, CommentAccess> user id => what this user gets instead of the default */
    public array $grants = [];

    /** @var array<string, ?string> notification kind => own title key, null = not sent */
    public array $notices = [];

    public int $snapshots = 0;

    /** @param array<string, ?int> $objects id => owner's user id */
    public function __construct(
        public array $objects = [],
        private readonly string $scope = 'phpunit',
    ) {
    }

    public function scope(): string
    {
        return $this->scope;
    }

    public function access(?User $viewer, string $subjectId): CommentAccess
    {
        if (!array_key_exists($subjectId, $this->objects)) {
            return CommentAccess::None;
        }
        if ($viewer === null) {
            return CommentAccess::Read;
        }
        if (isset($this->grants[$viewer->id])) {
            return $this->grants[$viewer->id];
        }
        if ($this->objects[$subjectId] === $viewer->id) {
            return CommentAccess::Moderate;
        }

        return $this->closed[$subjectId] ?? false ? CommentAccess::Read : CommentAccess::Write;
    }

    public function ownerId(string $subjectId): ?int
    {
        return $this->objects[$subjectId] ?? null;
    }

    public function closedReason(?User $viewer, string $subjectId): ?string
    {
        return $this->reasons[$subjectId] ?? null;
    }

    public function snapshot(string $subjectId): ?SubjectSnapshot
    {
        $this->snapshots++;

        return array_key_exists($subjectId, $this->objects)
            ? new SubjectSnapshot(
                'SEAM-OBJECT-' . $subjectId,
                '/phpunit/objects/' . $subjectId,
                '',
                $this->objects[$subjectId],
            )
            : null;
    }

    public function premoderated(string $subjectId): bool
    {
        return $this->premoderated[$subjectId] ?? false;
    }

    public function commentNotice(string $kind): ?string
    {
        return array_key_exists($kind, $this->notices) ? $this->notices[$kind] : 'discussion.notify.' . $kind;
    }
}
