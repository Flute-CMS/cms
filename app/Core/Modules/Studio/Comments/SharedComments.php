<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Comments;

use Throwable;

/**
 * Open threads on a shared draft, read only: the share link is the permission.
 * A failure hides the list, never the page.
 */
final class SharedComments
{
    public static function html(): string
    {
        try {
            $page = CommentRules::page(request()->getPathInfo() ?: '/');
            /** @var CommentStore $store */
            $store = app(CommentStore::class);
            $threads = $store->threads($page, 'open');
        } catch (Throwable) {
            return '';
        }

        return $threads === [] ? '' : view('studio::site.comments-shared', ['threads' => $threads])->render();
    }
}
