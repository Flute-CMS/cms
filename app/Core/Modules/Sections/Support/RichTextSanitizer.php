<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Support;

use Flute\Core\Markdown\Parser;

/**
 * Wrapper around the core DOM sanitizer (Flute\Core\Markdown\Parser::parse(safe)):
 * tag/attr whitelist, ban on* handlers and javascript:/data: links,
 * forced rel="noopener noreferrer". Sanitization happens on WRITE;
 * the view prints settings.content via {!! !!}.
 */
final class RichTextSanitizer
{
    public static function sanitize(string $html): string
    {
        return ( new Parser() )->parse($html, true);
    }
}
