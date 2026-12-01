<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Contracts;

/**
 * A CommentableSubject that words its own site notifications or turns them off. Without it the core sends
 * `discussion.notify.<kind>`.
 */
interface CommentNoticeInterface
{
    /**
     * @param string $kind `posted`, `replied`, `approved` or `hidden`
     * @return ?string the translation key of the notification's title (`:name` = author, `:title` = object), null = none
     */
    public function commentNotice(string $kind): ?string;
}
