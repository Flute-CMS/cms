<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Restrictions;

use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Moderation\UserLookup;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Surfaces\Values\Field;

/** Restrictions as records of the moderation page; the people of a whole list are read in one batch. */
final class RestrictionItems
{
    public const LIFT = 'lift';

    public function __construct(
        private readonly WriteRestrictions $restrictions,
        private readonly UserLookup $lookup,
    ) {
    }

    /**
     * @param list<WriteRestriction> $rows
     * @param bool $liftable offer "Lift" where the actor may
     * @return list<InboxItem>
     */
    public function of(array $rows, Actor $actor, bool $liftable = false): array
    {
        $people = [];
        foreach ($rows as $row) {
            array_push($people, $row->userId, $row->createdBy, $row->liftedBy);
        }
        $users = $this->lookup->users($people);
        $players = $this->lookup->playerIds(array_column($rows, 'userId'));
        $mayLift = $liftable && $actor->user() !== null && $actor->can(WriteRestrictions::PERMISSION);
        $now = new DateTimeImmutable();

        $items = [];
        foreach ($rows as $row) {
            $target = $users[$row->userId] ?? null;
            $name = $target instanceof User ? (string) $target->name : '#' . $row->userId;
            $scope = $this->restrictions->scopeLabel($row->scope);
            $until = $row->until === null
                ? __('moderation.term.forever')
                : __('moderation.line.until', ['until' => WriteRestrictions::untilText($row->until)]);
            [$state, $tone] = match (true) {
                $row->liftedAt !== null => ['moderation.state.lifted', Badge::TONE_NEUTRAL],
                !$row->isActive($now) => ['moderation.state.expired', Badge::TONE_NEUTRAL],
                default => ['moderation.state.active', Badge::TONE_WARNING],
            };

            $facts = [
                ['label' => __('moderation.facts.user'), 'value' => $name],
                ['label' => __('moderation.facts.scope'), 'value' => $scope],
                ['label' => __('moderation.facts.until'), 'value' => $until],
                [
                    'label' => __('moderation.facts.by'),
                    'value' => isset($users[$row->createdBy])
                        ? (string) $users[$row->createdBy]->name
                        : __('moderation.facts.system'),
                ],
            ];
            if ($row->liftedAt !== null) {
                $facts[] = [
                    'label' => __('moderation.facts.lifted_by'),
                    'value' => trim(
                        ( isset($users[$row->liftedBy]) ? $users[$row->liftedBy]->name : __('moderation.facts.system') )
                        . ( $row->liftReason !== null ? ' · ' . $row->liftReason : '' ),
                    ),
                ];
            }

            $items[] = new InboxItem(
                (string) $row->id,
                $row->until === null
                    ? __('moderation.item.title_forever')
                    : __('moderation.item.title_until', ['until' => WriteRestrictions::untilText($row->until)]),
                object: $name . ' · ' . mb_strtolower($scope),
                url: $target instanceof User ? $target->profileUrlForViewer() : null,
                at: $row->createdAt,
                state: __($state),
                tone: $tone,
                actions: $mayLift
                && $row->isActive($now)
                && $target instanceof User
                && WriteRestrictions::outranks($actor->user(), $target)
                    ? [self::liftAction()]
                    : [],
                body: $row->reason,
                facts: $facts,
                playerId: $players[$row->userId] ?? null,
                staffId: $row->createdBy,
            );
        }

        return $items;
    }

    private static function liftAction(): QuickAction
    {
        return new QuickAction(self::LIFT, 'moderation.actions.lift', 'sl.linear.chat-round', fields: [
            new Field('note', 'moderation.form.lift_note', max: 255, description: 'moderation.form.lift_note_hint'),
        ]);
    }
}
