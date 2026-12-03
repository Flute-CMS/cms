<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Site;

/** What an editor sees in Studio mode: every layer's draft, read once, never cached. */
final class DraftSite implements SiteSnapshot
{
    /** @var array<string, array|string>|null */
    private ?array $drafts = null;

    public function __construct(
        private readonly SiteLayers $layers,
    ) {
    }

    public function layer(string $layer): array|string
    {
        return $this->drafts()[$layer] ?? SiteLayers::blank($layer);
    }

    /** What visitors have of the layer right now: for a viewer who may see the draft but not this layer of it. */
    public function live(string $layer): array|string
    {
        return SitePublisher::draftOf($layer, $this->layers->get($layer)['published']);
    }

    public function revision(): string
    {
        return 'd' . substr(md5(serialize($this->drafts())), 0, 12);
    }

    /** @return array<string, array|string> */
    private function drafts(): array
    {
        return $this->drafts ??= $this->layers->drafts();
    }
}
