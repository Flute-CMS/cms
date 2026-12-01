<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Surface;

use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Support\UrlSanitizer;

/**
 * Base for surfaces (Modal, Sidebar, Popover): a UI node that opens over or beside the page, declaratively or via flute:surface.open.
 *
 * @phpstan-consistent-constructor
 */
abstract class Surface extends Component
{
    /**
     * @param string $id Stable surface identifier used by the JS runtime to
     *                    target this surface (data-flute-surface) and by
     *                    `flute:surface.open` / `flute:surface.close` payloads.
     */
    public function __construct(string $id)
    {
        parent::__construct($this->surfaceType(), $id);
    }

    /**
     * The unused second parameter keeps the signature compatible with {@see Component::make()}; a surface derives its type from its class.
     */
    public static function make(string $id, ?string $ignored = null): static
    {
        return new static($id);
    }

    /**
     * Stable type discriminator sent in the `flute:surface.open` payload.
     */
    abstract public function surfaceType(): string;

    public function title(string $title): static
    {
        return $this->prop('title', $title);
    }

    /**
     * Size token (sm|md|lg|xl|2xl). Interpreted by the renderer/JS into a width.
     */
    public function width(string $width): static
    {
        return $this->prop('width', $width);
    }

    public function dirtyGuard(bool $enabled = true): static
    {
        return $this->prop('dirtyGuard', $enabled);
    }

    /**
     * Custom message shown by the dirty guard when the user tries to close
     * with unsaved changes. Implies the guard is on.
     */
    public function dirtyMessage(string $message): static
    {
        $this->prop('dirtyGuard', true);

        return $this->prop('dirtyMessage', $message);
    }

    /**
     * Lazy fragment endpoint the JS runtime fetches to populate the surface
     * body. Sanitized to reject script-bearing schemes (javascript:, data:, …).
     */
    public function url(string $url): static
    {
        return $this->prop('url', UrlSanitizer::sanitize($url));
    }

    /**
     * Where the surface attaches (e.g. left|right for a sidebar,
     * or an anchor side for a popover). Concrete surfaces may set a default.
     */
    public function placement(string $placement): static
    {
        return $this->prop('placement', $placement);
    }
}
