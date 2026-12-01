<?php

declare(strict_types = 1);

namespace Flute\Core\Markdown;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Discussion\Wire\CommentHtml;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Wire\Contracts\WireSurface;

/** "Preview" of the kit editor: the text of one field rendered the way the site will show it. */
final class PreviewSurface implements WireSurface
{
    public const ID = 'editor';

    private const MAX_LENGTH = 20000;
    private const PER_MINUTE = 30;

    public function __construct(
        private readonly CommentHtml $comments,
    ) {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return user()->getCurrentUser() !== null;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make(
            'preview',
        )->handler(function (PageContext $ctx): ActionResult {
            $target = (string) $ctx->input('target', '');
            $field = (string) $ctx->input('field', '');
            if (
                preg_match('/\Aeditor-[a-z0-9-]{1,40}\z/', $target) !== 1
                || preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $field) !== 1
            ) {
                return ActionResult::make();
            }

            try {
                throttler()->throttle(
                    ['action' => 'editor.preview', 'user' => (string) user()->getCurrentUser()?->id],
                    self::PER_MINUTE,
                    60,
                );
            } catch (TooManyRequestsException) {
                return ActionResult::make()->toast(__('editor.kit.too_fast'), 'error');
            }

            $text = mb_substr((string) $ctx->input($field, ''), 0, self::MAX_LENGTH);
            $html = match (true) {
                trim($text) === '' => '',
                $ctx->input('comment') === '1' => $this->comments->render($text, user()->getCurrentUser()),
                default => markdown()->parseMarkdown($text),
            };

            return ActionResult::make()->replace(
                '#' . $target,
                (string) view('ui::partials.editor-preview', [
                    'id' => $target,
                    'html' => $html,
                ]),
            );
        }));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }
}
