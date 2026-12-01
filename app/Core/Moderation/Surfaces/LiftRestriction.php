<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Surfaces;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Modules\Profile\Contracts\UserCardAction;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;

/** "Allow writing again": offered only while the user has a restriction in force. */
final class LiftRestriction implements UserCardAction
{
    public const ID = 'moderation.lift';

    public function __construct(
        private readonly WriteRestrictions $restrictions,
    ) {
    }

    public function getAction(User $subject, ?User $viewer): ?QuickAction
    {
        if (
            $viewer === null
            || !Actor::fromUser($viewer)->can(WriteRestrictions::PERMISSION)
            || !WriteRestrictions::outranks($viewer, $subject)
            || $this->restrictions->activeAll($subject) === []
        ) {
            return null;
        }

        return new QuickAction(
            self::ID,
            'moderation.actions.lift',
            'sl.linear.chat-round',
            confirm: 'moderation.confirm.lift',
            order: 61,
            visibility: Audience::PUBLIC,
            confirmText: 'moderation.confirm.lift_text',
        );
    }

    public function handle(User $subject, FluteRequest $request): mixed
    {
        $viewer = user()->getCurrentUser();
        if ($this->getAction($subject, $viewer) === null) {
            return ActionResult::make()->toast(__('moderation.errors.denied'), 'error');
        }

        foreach ($this->restrictions->activeAll($subject) as $restriction) {
            $this->restrictions->lift($restriction, $viewer);
        }

        return __('moderation.done.lifted', ['name' => $subject->name]);
    }
}
