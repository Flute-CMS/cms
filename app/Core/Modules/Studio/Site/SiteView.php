<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Site;

use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Revisions\FrozenView;
use Flute\Core\Modules\Studio\Wire\StudioThemeSurface;
use Flute\Core\Runtime\RequestMark;

/**
 * The one snapshot a request renders from: the draft only inside Studio or a draft preview, else the live site.
 */
final class SiteView
{
    private ?SiteSnapshot $current = null;

    private readonly RequestMark $request;

    public function __construct(
        private readonly SiteLayers $layers,
        private readonly ?FrozenView $frozen = null,
    ) {
        $this->request = new RequestMark();
    }

    /** A stored version or a shared draft (FrozenView) wins over both. */
    public function current(): SiteSnapshot
    {
        // A worker keeps this object: the editor's draft must not answer the visitor served next.
        if ($this->request->changed()) {
            $this->current = null;
        }

        return $this->current ??= $this->frozen?->current() ?? $this->for(
            StudioThemeSurface::isEditor(),
            self::param(),
        );
    }

    public function for(bool $editor, string $studio): SiteSnapshot
    {
        return $editor && StudioInjector::modeOf($studio) !== ''
            ? new DraftSite($this->layers)
            : new PublishedSite($this->layers);
    }

    public function isDraft(): bool
    {
        return $this->current() instanceof DraftSite;
    }

    private static function param(): string
    {
        return function_exists('request') ? StudioInjector::requested() : '';
    }
}
