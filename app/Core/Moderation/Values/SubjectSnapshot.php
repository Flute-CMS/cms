<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Values;

/** What a reported object looks like right now. Shown to moderators and copied into the report. */
final class SubjectSnapshot
{
    public const MAX_PREVIEW = 500;

    /**
     * @param string $title what it is, e.g. "Reply in “Server rules”"
     * @param string $url where a moderator opens it; http(s) or site-relative
     * @param string $preview its text; cut to {@see MAX_PREVIEW}
     * @param ?int $ownerId the site account that wrote it — the one a restriction falls on
     * @param bool $markdown the text is Markdown: the core renders it in safe mode, otherwise it is shown as typed
     */
    public function __construct(
        public readonly string $title,
        public readonly string $url,
        public readonly string $preview,
        public readonly ?int $ownerId = null,
        public readonly bool $markdown = false,
    ) {
    }
}
