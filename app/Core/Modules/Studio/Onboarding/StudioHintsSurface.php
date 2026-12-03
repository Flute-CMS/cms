<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Onboarding;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Studio\Wire\StudioThemeSurface;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * Hint, welcome and checklist state of the signed-in editor. `state {patch: JSON, reset?}` writes and answers it;
 * named `state` so the editor's wire client treats it as quiet (no save status, not held by an AI run).
 */
final class StudioHintsSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.hints';

    public const EVENT_STATE = 'studio:hints.state';

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return StudioThemeSurface::isEditor();
    }

    public function actions(PageContext $context): ActionRegistry
    {
        // The person's own hint progress, not a site change: kept out of the audit journal.
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('state')
                ->handler(fn(PageContext $ctx) => $this->state($ctx))
                ->readOnly(),
        );
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function state(PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();

        if (!$user instanceof User) {
            return ActionResult::make()->event(self::EVENT_STATE, ['status' => 'refused']);
        }

        $raw = $context->input('patch', '');
        $patch = is_string($raw) ? json_decode($raw, true) : null;

        if (is_array($patch) || $context->input('reset') === '1') {
            HintState::save($user, is_array($patch) ? $patch : [], $context->input('reset') === '1');
        }

        return ActionResult::make()->event(self::EVENT_STATE, ['status' => 'ok', 'state' => HintState::of($user)]);
    }
}
