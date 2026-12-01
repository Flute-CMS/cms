<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion;

use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\Contracts\CommentableSubject;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;
use InvalidArgumentException;

/** Kinds of objects that carry a comment thread, by type. A module registers its own in `boot()`. */
final class CommentableRegistry
{
    private const TYPE_PATTERN = '/\A[a-z][a-z0-9_.-]{0,47}\z/';

    /** @var array<string, CommentableSubject> */
    private array $subjects = [];

    /** @throws InvalidArgumentException when the type is not a plain dotted name or is taken */
    public function register(string $type, CommentableSubject $subject): void
    {
        if (preg_match(self::TYPE_PATTERN, $type) !== 1 || isset($this->subjects[$type])) {
            throw new InvalidArgumentException(sprintf(
                'Commentable type "%s" is malformed or already registered.',
                $type,
            ));
        }

        $this->subjects[$type] = $subject;
    }

    public function has(string $type): bool
    {
        return isset($this->subjects[$type]);
    }

    public function get(string $type): ?CommentableSubject
    {
        return $this->subjects[$type] ?? null;
    }

    /** @return array<string, CommentableSubject> */
    public function all(): array
    {
        return $this->subjects;
    }

    /**
     * What this viewer may do in the thread right now: the subject's answer, raised to
     * `Moderate` for a site moderator who can see the object at all.
     */
    public function access(?User $viewer, string $type, string $subjectId): CommentAccess
    {
        $subject = $this->subjects[$type] ?? null;
        if ($subject === null || $subjectId === '' || strlen($subjectId) > 64 || !config('discussion.enabled', true)) {
            return CommentAccess::None;
        }

        $access = $subject->access($viewer, $subjectId);

        return $access !== CommentAccess::None && Actor::fromUser($viewer)->can(WriteRestrictions::PERMISSION)
            ? CommentAccess::Moderate
            : $access;
    }
}
