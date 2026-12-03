<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Values;

use DateTimeImmutable;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\QuickAction;

final class InboxItem
{
    /**
     * @param ?string $object what the item is about (a player, a post), as shown in the list
     * @param ?string $url where the item or its object opens
     * @param ?string $state short status text
     * @param string $tone one of {@see Badge}::TONE_*, colours the status
     * @param list<QuickAction> $actions what this actor may do to the item right now
     * @param ?string $body what the item says, plain text: shown escaped, line breaks kept
     * @param list<array{label: string, value: string}> $facts short labelled details of the item (server, map, evidence)
     * @param ?int $playerId the player the item is about (the author of an appeal); the core shows who that is
     * @param ?DateTimeImmutable $dueAt when the item should be decided by; past it the core marks the item overdue
     * @param list<Evidence> $evidence what the decision rests on, shown between the text and the player
     * @param ?int $staffId the site account of the staff member who made the record, in a team feed
     * @param bool $markdown `body` is Markdown: the core renders it in safe mode, otherwise it is shown as typed
     * @param ?int $userId the site account the item is about, shown when that account has no player
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly ?string $author = null,
        public readonly ?string $object = null,
        public readonly ?string $url = null,
        public readonly ?DateTimeImmutable $at = null,
        public readonly ?string $state = null,
        public readonly string $tone = Badge::TONE_NEUTRAL,
        public readonly bool $urgent = false,
        public readonly array $actions = [],
        public readonly ?string $body = null,
        public readonly array $facts = [],
        public readonly ?int $playerId = null,
        public readonly ?DateTimeImmutable $dueAt = null,
        public readonly array $evidence = [],
        public readonly ?int $staffId = null,
        public readonly bool $markdown = false,
        public readonly ?int $userId = null,
    ) {
    }

    public function overdue(?DateTimeImmutable $now = null): bool
    {
        return $this->dueAt !== null && $this->dueAt < ( $now ?? new DateTimeImmutable() );
    }

    /**
     * Players the evidence names or quotes.
     *
     * @return list<int>
     */
    public function evidencePlayerIds(): array
    {
        $ids = [];
        foreach ($this->evidence as $evidence) {
            if ($evidence instanceof Evidence) {
                array_push($ids, ...$evidence->playerIds, ...array_filter([$evidence->playerId]));
            }
        }

        return $ids;
    }

    /** An action that posts, by id; a link or a fragment is never run. */
    public function action(string $id): ?QuickAction
    {
        foreach ($this->actions as $action) {
            if ($action instanceof QuickAction && $action->id === $id && $action->runs()) {
                return $action;
            }
        }

        return null;
    }
}
