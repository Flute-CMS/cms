<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Moderation;

use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Contracts\ReportableSubject;
use Flute\Core\Moderation\Values\ModerationAction;
use Flute\Core\Moderation\Values\SubjectSnapshot;
use RuntimeException;

/** A reportable kind the way a module would declare one: objects live in memory. */
final class FakeReportable implements ReportableSubject
{
    /** @var list<string> "action:id" in the order they were carried out */
    public array $performed = [];

    public int $snapshots = 0;

    public bool $failing = false;

    /** @param array<string, array{text: string, owner: ?int}> $objects by id */
    public function __construct(
        public array $objects = [],
        private readonly string $scope = 'phpunit',
    ) {
    }

    public function label(): string
    {
        return 'SEAM-KIND';
    }

    public function scope(): string
    {
        return $this->scope;
    }

    public function snapshot(string $id): ?SubjectSnapshot
    {
        $this->snapshots++;
        $object = $this->objects[$id] ?? null;

        return $object === null
            ? null
            : new SubjectSnapshot('SEAM-TITLE-' . $id, '/phpunit/objects/' . $id, $object['text'], $object['owner']);
    }

    public function actions(string $id, User $moderator): array
    {
        return [
            new ModerationAction('hide', 'SEAM-HIDE'),
            new ModerationAction('delete', 'SEAM-DELETE', danger: true, icon: 'sl.linear.trash-bin-minimalistic'),
            new ModerationAction('Bad Key', 'dropped'),
        ];
    }

    public function perform(string $action, string $id, User $moderator): void
    {
        if ($this->failing) {
            throw new RuntimeException('SEAM-INTERNAL-DETAIL');
        }
        $this->performed[] = $action . ':' . $id;
        unset($this->objects[$id]);
    }
}
