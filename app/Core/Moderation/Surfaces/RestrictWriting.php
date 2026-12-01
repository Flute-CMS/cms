<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Surfaces;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Exceptions\ModerationDenied;
use Flute\Core\Moderation\Restrictions\RestrictionForm;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Modules\Profile\Contracts\UserCardAction;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;

/** "Forbid writing" on a user, for whoever moderates and outranks that user. */
final class RestrictWriting implements UserCardAction
{
    public const ID = 'moderation.restrict';

    public function __construct(
        private readonly WriteRestrictions $restrictions,
        private readonly RestrictionForm $form,
    ) {
    }

    public function getAction(User $subject, ?User $viewer): ?QuickAction
    {
        if (
            $viewer === null
            || !Actor::fromUser($viewer)->can(WriteRestrictions::PERMISSION)
            || !WriteRestrictions::outranks($viewer, $subject)
        ) {
            return null;
        }

        return new QuickAction(
            self::ID,
            'moderation.actions.restrict',
            'tb.outline.message-off',
            'danger',
            order: 60,
            fields: $this->form->fields(),
            visibility: Audience::PUBLIC,
        );
    }

    public function handle(User $subject, FluteRequest $request): mixed
    {
        $viewer = user()->getCurrentUser();
        if ($this->getAction($subject, $viewer) === null) {
            return ActionResult::make()->toast(__('moderation.errors.denied'), 'error');
        }

        $asked = $this->form->read((array) $request->input());
        if ($asked['error'] !== null) {
            return ActionResult::make()->validationErrors([$asked['error'] => __('moderation.errors.term')]);
        }

        try {
            $row = $this->restrictions->restrict(
                $subject,
                $asked['scope'],
                $asked['until'],
                $asked['reason'],
                $viewer,
                reasonUrl: $asked['url'],
            );
        } catch (ModerationDenied) {
            return ActionResult::make()->toast(__('moderation.errors.denied'), 'error');
        }

        return __('moderation.done.restricted_' . ( $row->until === null ? 'forever' : 'until' ), [
            'name' => $subject->name,
            'until' => WriteRestrictions::untilText($row->until),
        ]);
    }
}
