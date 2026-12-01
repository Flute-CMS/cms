<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Contracts;

use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Values\ModerationAction;
use Flute\Core\Moderation\Values\SubjectSnapshot;

/**
 * One kind of site object visitors may report (a post, a message, a review). The module
 * registers it in {@see \Flute\Core\Moderation\ReportableRegistry} and gets the button, the
 * form, the queue and the decisions from the core; hiding or deleting the object is its own job.
 */
interface ReportableSubject
{
    /** Name of the kind, a translation key or plain text: "Forum post". */
    public function label(): string;

    /** The write scope the object belongs to: restricting its author starts from it. */
    public function scope(): string;

    /** The object as it is now; null when it is gone or already hidden from everyone. */
    public function snapshot(string $id): ?SubjectSnapshot;

    /**
     * What this moderator may do to the object. The first one is offered as the main decision.
     *
     * @return list<ModerationAction>
     */
    public function actions(string $id, User $moderator): array;

    /** Carries one of {@see actions()} out; throws when it cannot. */
    public function perform(string $action, string $id, User $moderator): void;
}
