<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Modules\Studio\Comments\CommentRules;
use Flute\Core\Modules\Studio\Comments\CommentStore;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Wire\Contracts\StaffSurface;
use InvalidArgumentException;

/**
 * Canvas comments (share links still show them): every action needs the Studio edit right; removing needs authorship too.
 * Each write answers with the fresh thread list of the page the panel shows.
 */
final class StudioCommentsSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.comments';

    public const EVENT = 'studio:comments.state';

    public const WRITE_SCOPE = 'studio.comments';

    public const ACTIONS = ['list', 'people', 'open', 'reply', 'resolve', 'reopen', 'remove'];

    public function __construct(
        private readonly CommentStore $store,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can(EditTarget::PERMISSION);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        foreach (self::ACTIONS as $action) {
            $registry->register(ActionDescriptor::make($action)
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->handle($action, $ctx)));
        }

        return $registry;
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function handle(string $action, PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();

        if (!$user instanceof User) {
            return ActionResult::make()->toast(__('studio-editing.comments.errors.forbidden'), 'error');
        }

        if ($action === 'people') {
            return ActionResult::make()->event(self::EVENT, ['people' => $this->store->people()]);
        }

        $thread = is_numeric($context->input('thread')) ? (int) $context->input('thread') : 0;
        $done = '';

        try {
            if ($action === 'open' || $action === 'reply') {
                app(WriteRestrictions::class)->assertCanWrite($user, self::WRITE_SCOPE);
            }
            match ($action) {
                'open' => $this->store->open($user, $context->all()),
                'reply' => $this->store->reply($user, $thread, $context->all()),
                'resolve', 'reopen' => $this->store->resolve($thread, $user, $action === 'resolve'),
                'remove' => $this->store->remove(
                    is_numeric($context->input('id')) ? (int) $context->input('id') : 0,
                    $user,
                ),
                default => null,
            };
            $done = $action === 'list' ? '' : $action;
        } catch (InvalidArgumentException $e) {
            return $this->state($context, $user)->toast(self::message($e->getMessage()), 'error');
        } catch (WriteRestrictedException $e) {
            return $this->state($context, $user)->toast($e->getMessage(), 'error');
        }

        return $this->state($context, $user, $done);
    }

    private function state(PageContext $context, User $user, string $done = ''): ActionResult
    {
        $asked = $context->input('page', ''); // @mago-expect analysis:mixed-assignment — raw request input
        $scope = $context->input('scope') === 'all' || !is_string($asked) ? '' : $asked;

        try {
            $page = $scope === '' ? '' : CommentRules::page($scope);
        } catch (InvalidArgumentException) {
            $page = '/';
        }

        return ActionResult::make()->event(self::EVENT, [
            'threads' => $this->store->threads($page, CommentRules::status($context->input('status')), $user->id),
            'done' => $done,
        ]);
    }

    private static function message(string $code): string
    {
        $key = 'studio-editing.comments.errors.' . $code;
        $text = __($key);

        return $text === $key ? __('studio-editing.comments.errors.invalid') : $text;
    }
}
