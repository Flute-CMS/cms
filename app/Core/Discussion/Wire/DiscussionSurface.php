<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentableRegistry;
use Flute\Core\Discussion\CommentAccess;
use Flute\Core\Discussion\Comments;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Discussion\Exceptions\DiscussionDenied;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Discussion\Thread;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Moderation\Exceptions\ContentBlockedException;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Surfaces\QuickActionSurface;
use Flute\Core\Wire\Contracts\WireSurface;

/**
 * Every request of a comment thread and of a reactions row. Anyone may address the surface:
 * each action asks the object again what the current user may do, and a comment is always
 * found by its own id, never by a type and object the client sent along.
 */
final class DiscussionSurface implements WireSurface
{
    public const ID = 'discussion';

    public const THREAD = 'thread';
    public const MORE = 'list';
    public const REPLY = 'reply';
    public const EDIT = 'edit';

    private const FIELD_ERRORS = ['empty', 'too_long', 'duplicate', 'window', 'sticker'];
    private const REACTIONS_PER_MINUTE = 60;

    public function __construct(
        private readonly CommentableRegistry $registry,
        private readonly Comments $comments,
        private readonly CommentWriter $writer,
        private readonly Reactions $reactions,
        private readonly ThreadView $view,
        private readonly ReactionStrip $strip,
        private readonly EmojiPicker $picker,
    ) {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return true;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();
        $registry->register(ActionDescriptor::make('post')->handler($this->guarded($this->post(...), 'body')));
        $registry->register(ActionDescriptor::make('edit')->handler($this->guarded($this->edit(...), 'text')));
        $registry->register(ActionDescriptor::make('react')->handler($this->guarded($this->react(...))));
        foreach (['delete', 'hide', 'restore', 'approve', 'pin', 'unpin'] as $name) {
            $registry->register(ActionDescriptor::make($name)->handler($this->guarded(
                fn(PageContext $ctx, User $user): ActionResult => $this->decide($name, $ctx, $user),
            )));
        }

        return $registry;
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        $viewer = user()->getCurrentUser();

        if ($fragmentId === EmojiPicker::FRAGMENT) {
            $picker = $this->picker->of(
                (string) $context->input('mode', ''),
                (string) $context->input('type', ''),
                $viewer,
            );

            return $picker === null ? null : (string) view('ui::partials.discussion.picker', ['picker' => $picker]);
        }

        // A thread reloads itself under its own DOM id: several threads on a page stay apart.
        if (str_starts_with($fragmentId, 'discussion-')) {
            $fragmentId = self::THREAD;
        }
        if ($fragmentId === self::THREAD || $fragmentId === self::MORE) {
            $cursor = (int) $context->input('cursor', 0);
            $thread = $this->view->thread(
                (string) $context->input('type', ''),
                (string) $context->input('id', ''),
                $viewer,
                [
                    'order' => (string) $context->input('order', ''),
                    'limit' => (int) $context->input('limit', 0) ?: null,
                    'compact' => $context->input('compact') === '1',
                    'cursor' => $fragmentId === self::MORE && $cursor > 0 ? $cursor : null,
                    'reply' => (int) $context->input('reply', 0) ?: null,
                    'focus' => (int) $context->input('focus', 0) ?: null,
                    'shown' => (int) $context->input('shown', 0),
                ],
            );

            return (
                $thread === null
                    ? null
                    : (string) view('ui::partials.discussion.' . ( $fragmentId === self::MORE ? 'page' : 'thread' ), [
                        'thread' => $thread,
                    ])
            );
        }

        $comment = Comment::findByPK((int) $context->input('comment_id', 0));
        if (!$comment instanceof Comment || $viewer === null || $comment->deletedAt !== null) {
            return null;
        }
        $access = $this->registry->access($viewer, $comment->subjectType, $comment->subjectId);
        $moderate = $access === CommentAccess::Moderate;
        $writable =
            $this->view->form($viewer, $access, (string) $this->registry->get($comment->subjectType)?->scope())[0]
            === ThreadView::FORM_OPEN;
        if (!$writable || !Thread::visible($comment, $viewer, $moderate)) {
            return null;
        }

        if ($fragmentId === self::REPLY && $comment->isPublic()) {
            return (string) view('ui::partials.discussion.form', [
                'mode' => 'reply',
                'field' => 'reply_' . ( $comment->parentId ?? $comment->id ),
                'to' => $comment->parentId === null ? null : $this->view->authorName($comment),
                'hidden' => [
                    'type' => $comment->subjectType,
                    'id' => $comment->subjectId,
                    'parent_id' => $comment->id,
                ],
                'cancel' => true,
            ]);
        }
        if ($fragmentId === self::EDIT && $comment->userId === $viewer->id && CommentWriter::editable($comment)) {
            return (string) view('ui::partials.discussion.form', [
                'mode' => 'edit',
                'field' => 'text',
                'value' => $comment->body,
                'hidden' => ['comment_id' => $comment->id],
            ]);
        }

        return null;
    }

    private function post(PageContext $ctx, User $user): ActionResult
    {
        $type = (string) $ctx->input('type', '');
        $subjectId = (string) $ctx->input('id', '');
        $parentId = (int) $ctx->input('parent_id', 0);
        $comment = $this->writer->post(
            $user,
            $type,
            $subjectId,
            (string) $ctx->input(self::field($ctx), ''),
            $parentId > 0 ? $parentId : null,
        );
        $result = $comment->status === Comment::PENDING
            ? ActionResult::make()->toast(__('discussion.done.pending'), 'info')
            : ActionResult::make();

        if ($comment->parentId !== null) {
            return $this->redrawn($result, $comment, $user, true);
        }

        return $this->reloaded($result, $type, $subjectId, [
            'order' => (string) $ctx->input('order', ''),
            'focus' => $comment->id,
        ]);
    }

    private function edit(PageContext $ctx, User $user): ActionResult
    {
        $comment = $this->found($ctx);
        $this->writer->edit($user, $comment, (string) $ctx->input('text', ''));

        return $this->redrawn(ActionResult::make()->closeSurface(QuickActionSurface::MODAL), $comment, $user, true);
    }

    private function decide(string $name, PageContext $ctx, User $user): ActionResult
    {
        $comment = $this->found($ctx);
        match ($name) {
            'delete' => $this->writer->delete($user, $comment),
            'hide' => $this->writer->hide($user, $comment),
            'restore' => $this->writer->restore($user, $comment),
            'approve' => $this->writer->approve($user, $comment),
            default => $this->writer->pin($user, $comment),
        };
        $result = ActionResult::make();
        if ($name === 'hide') {
            $result->toastWithActions(__('discussion.done.hide'), [[
                'label' => __('discussion.actions.restore'),
                'wire' => ['surface' => self::ID, 'action' => 'restore', 'params' => ['comment_id' => $comment->id]],
            ]]);
        }
        if ($name !== 'pin' && $name !== 'unpin') {
            return $this->redrawn($result, $comment, $user);
        }

        return $this->reloaded($result, $comment->subjectType, $comment->subjectId, [
            'focus' => $comment->id,
            'shown' => (int) $ctx->input('shown', 0),
        ]);
    }

    /**
     * The page fetches the whole thread itself: its markup does not fit the answer headers.
     *
     * @param array<string, scalar> $params
     */
    private function reloaded(ActionResult $result, string $type, string $subjectId, array $params): ActionResult
    {
        return $result->reload(ThreadView::domId($type, $subjectId), ['type' => $type, 'id' => $subjectId] + $params);
    }

    private function react(PageContext $ctx, User $user): ActionResult
    {
        $type = (string) $ctx->input('type', '');
        $subjectId = (string) $ctx->input('id', '');
        throttler()->throttle(
            ['action' => 'discussion.react', 'user' => (string) $user->id],
            self::REACTIONS_PER_MINUTE,
            60,
        );
        $this->reactions->toggle($user, $type, $subjectId, (string) $ctx->input('key', ''));
        $comment = $type === Reactions::COMMENT ? Comment::findByPK((int) $subjectId) : null;
        if ($comment instanceof Comment) {
            return $this->redrawn(ActionResult::make(), $comment, $user);
        }
        $row = $this->strip->of($type, $subjectId, $user);

        return (
            $row === null
                ? ActionResult::make()
                : ActionResult::make()->replace(
                    '#' . $row['id'],
                    (string) view('ui::partials.discussion.reactions', ['row' => $row]),
                )
        );
    }

    private function redrawn(ActionResult $result, Comment $comment, User $user, bool $mark = false): ActionResult
    {
        $top = Thread::root($comment);
        $branch = $top === null ? null : $this->view->branch($top, $user, $mark ? $comment->id : null);
        $thread = ThreadView::domId($comment->subjectType, $comment->subjectId);

        return $result->replace(
            '#comment-branch-' . ( $top->id ?? $comment->id ),
            $branch === null ? '' : (string) view('ui::partials.discussion.branch', ['branch' => $branch]),
        )->replace(
            '#' . $thread . '-count',
            (string) view('ui::partials.discussion.count', [
                'id' => $thread,
                'total' => $this->comments->count($comment->subjectType, $comment->subjectId),
            ]),
        );
    }

    /** Each form on a page names its text field its own way, so an error lands at that form. */
    private static function field(PageContext $ctx): string
    {
        $field = (string) $ctx->input('field', '');

        return preg_match('/\A(?:body|reply)_[a-z0-9]{1,16}\z/', $field) === 1 ? $field : 'body';
    }

    private function found(PageContext $ctx): Comment
    {
        $comment = Comment::findByPK((int) $ctx->input('comment_id', 0));
        if (!$comment instanceof Comment) {
            throw new DiscussionDenied('gone');
        }

        return $comment;
    }

    /**
     * @param callable(PageContext, User): ActionResult $handler
     * @param ?string $field form field a text error belongs to
     * @return callable(PageContext): ActionResult
     */
    private function guarded(callable $handler, ?string $field = null): callable
    {
        return static function (PageContext $ctx) use ($handler, $field): ActionResult {
            $user = user()->getCurrentUser();
            if ($user === null) {
                return ActionResult::make()->toast(__('discussion.errors.guest'), 'error');
            }
            if ($field === 'body') {
                $field = self::field($ctx);
            }

            try {
                return $handler($ctx, $user);
            } catch (WriteRestrictedException|ContentBlockedException $refused) {
                $message = $refused->getMessage();
            } catch (TooManyRequestsException) {
                $message = __('discussion.errors.too_fast');
            } catch (DiscussionDenied $denied) {
                $message = __('discussion.errors.' . $denied->getMessage(), [
                    'max' => (int) config('discussion.max_length', 4000),
                ]);
                if (!in_array($denied->getMessage(), self::FIELD_ERRORS, true)) {
                    return ActionResult::make()->toast($message, 'error');
                }
            }

            return (
                $field === null
                    ? ActionResult::make()->toast($message, 'error')
                    : ActionResult::make()->validationErrors([$field => $message])
            );
        };
    }
}
