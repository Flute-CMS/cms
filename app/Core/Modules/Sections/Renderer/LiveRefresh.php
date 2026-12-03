<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Renderer;

use Flute\Core\Modules\Sections\Sections\SectionContext;

/**
 * A block whose own markup carries `data-lx-live="30s"` re-fetches itself: the server, never the author,
 * writes the htmx attributes on the block wrapper, pointing at the published one-block fragment.
 * Nothing is emitted in the editor or for a render that has no public address.
 */
final class LiveRefresh
{
    public const INTERVALS = ['10s', '15s', '30s', '60s', '5m'];

    public const ROUTE = '/_sections/live';

    public const MARK = 'data-lx-live="';

    // Skips a poll nobody would see, and one that would reset what the visitor is using.
    private const WHEN = "!document.hidden&&this.getBoundingClientRect().top<innerHeight&&this.getBoundingClientRect().bottom>0&&!this.matches(':hover,:focus-within')&&!this.querySelector('[aria-expanded=true]')";

    /** @param list<array{html: string}> $children */
    public static function attributes(string $inner, array $children, SectionContext $ctx, string $id): string
    {
        if ($ctx->document === null || $ctx->isPreview() || $id === '' || !str_contains($inner, self::MARK)) {
            return '';
        }

        // A container must not poll because a block inside it does.
        $own = str_replace(array_column($children, 'html'), '', $inner);

        if (preg_match('/\s' . self::MARK . '(' . implode('|', self::INTERVALS) . ')"/', $own, $m) !== 1) {
            return '';
        }

        $id = htmlspecialchars($id, ENT_QUOTES);

        return (
            ' hx-get="'
            . htmlspecialchars(self::ROUTE . '/' . $ctx->document . '/', ENT_QUOTES)
            . $id
            . '" hx-trigger="every '
            . $m[1]
            . ' ['
            . self::WHEN
            . ']" hx-target="this" hx-swap="outerHTML" hx-select="[data-fs-id=\''
            . $id
            . '\']" hx-push-url="false"'
            // Links and forms inside the block keep their own requests: inheriting the poll's select would swap in nothing.
            . ' hx-disinherit="*"'
        );
    }
}
