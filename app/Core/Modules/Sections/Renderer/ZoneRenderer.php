<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Renderer;

use Flute\Core\Database\Entities\SectionZone;
use Flute\Core\Modules\Sections\Sections\ModuleDocuments;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Sections\Sections\ZoneSeeds;
use Flute\Core\Modules\Sections\Services\PublishedDocuments;

final class ZoneRenderer
{
    public const REQUEST_ATTRIBUTE = 'sections.zones.rendered';

    public const PARAM = 'studio';

    public const PERMISSION = 'sections.edit';

    public function __construct(
        private readonly ZoneRegistry $zones,
        private readonly SectionRenderer $renderer,
    ) {
    }

    public static function editor(): bool
    {
        return function_exists('user') && user()->isLoggedIn() && user()->can(self::PERMISSION);
    }

    public const DRAFT_PREVIEW = 'preview';

    public const DRAFT_SHARED = 'shared';

    /** @var (\Closure(bool): string)|null */
    private static ?\Closure $draftView = null;

    /**
     * Who else is shown the draft besides `?studio=`: bound by the editor that owns sticky previews and share
     * links. The callback gets «is an editor» and answers DRAFT_PREVIEW (the editor's preview goes on),
     * DRAFT_SHARED (a visitor's link to the live draft) or ''.
     *
     * @param (\Closure(bool): string)|null $view
     */
    public static function showDraftsWhen(?\Closure $view): void
    {
        self::$draftView = $view;
    }

    /** The draft is shown: inside Studio, and in a draft preview that follows the editor from page to page like the page itself. */
    public static function editing(): bool
    {
        return (
            self::editor()
            && function_exists('request')
            && ( request()->query->has(self::PARAM) || self::draftView(true) === self::DRAFT_PREVIEW )
        );
    }

    /** A share link of the live draft shows the zones' draft too. */
    public static function shared(): bool
    {
        return self::draftView(self::editor()) === self::DRAFT_SHARED;
    }

    private static function draftView(bool $editor): string
    {
        try {
            return self::$draftView === null ? '' : ( self::$draftView )($editor);
        } catch (\Throwable) {
            return '';
        }
    }

    public static function rendered(): array
    {
        if (!function_exists('request')) {
            return [];
        }

        $seen = request()->attributes->get(self::REQUEST_ATTRIBUTE, []);

        return is_array($seen) ? array_values($seen) : [];
    }

    public function render(string $key): string
    {
        if (!$this->known($key)) {
            return '';
        }

        $editor = self::editor();

        if ($editor) {
            self::remember($key);
        }

        $html = $this->body($key, self::editing());

        return $editor ? self::wrap($key, $html) : $html;
    }

    /** The zone's draft body as the canvas shows it: Studio repaints one zone without reloading the page. */
    public function draft(string $key): ?string
    {
        if (!$this->zones->has($key)) {
            return null;
        }

        // Before the first write Studio edits the seed it shows (a module's, or the theme's).
        $document = $this->document($key, true) ?? ModuleDocuments::seedOf($key);

        return $document === null ? '' : $this->renderer->render($document, self::context($key, true));
    }

    /**
     * The zone split by each block's `region`, blocks whose `show` fails left out —
     * for the theme layout to place in its own containers. Empty region = ''.
     *
     * @param list<string> $boosted regions whose links navigate through htmx (the theme's choice)
     * @return array<string, string>
     */
    public function regions(string $key, array $boosted = []): array
    {
        $out = array_fill_keys(ShellPlacement::REGIONS, '');

        if (!$this->known($key)) {
            return $out;
        }

        if (self::editor()) {
            self::remember($key);
        }

        $editing = self::editing();
        $document = $this->document($key, $editing);

        if ($document === null) {
            return $out;
        }

        foreach (ShellPlacement::regions($document['sections'] ?? [], self::frame(...)) as $region => $nodes) {
            $html = $nodes === []
                ? ''
                : $this->renderer->render(['sections' => $nodes] + $document, self::context($key, $editing));
            $out[$region] = $html === ''
                ? ''
                : ShellPlacement::region($key, $region, $html, in_array($region, $boosted, true));
        }

        return $out;
    }

    /** One block of the zone, its wrapper marked for an htmx out-of-band swap from a #main answer. */
    public function oob(string $key, string $type): string
    {
        $editing = self::editing();
        $document = $this->zones->has($key) ? $this->document($key, $editing) ?? [] : [];

        foreach (ShellPlacement::regions($document['sections'] ?? [], self::frame(...)) as $nodes) {
            foreach ($nodes as $node) {
                if (( $node['type'] ?? null ) === $type) {
                    $html = $this->renderer->render(['sections' => [$node]] + $document, self::context($key, $editing));

                    return ShellPlacement::oob($html);
                }
            }
        }

        return '';
    }

    /** What visitors see of the zone (its seed before the first publish); null = no such zone. */
    public function published(string $key): ?array
    {
        return $this->zones->has($key) ? $this->document($key, false) : null;
    }

    private function known(string $key): bool
    {
        if ($this->zones->has($key)) {
            return true;
        }

        logs('sections')->warning('sections.zone_unknown', ['key' => $key]);

        return false;
    }

    private function body(string $key, bool $editing): string
    {
        $document = $this->document($key, $editing);

        return $document === null ? '' : $this->renderer->render($document, self::context($key, $editing));
    }

    /** No row yet, or never published: the declared seed, read-only (a GET never writes). */
    private function document(string $key, bool $editing): ?array
    {
        if ($editing || self::shared()) {
            $zone = SectionZone::query()->where('key', $key)->fetchOne();
            $document = $zone instanceof SectionZone ? $zone->draft : null;
        } else {
            $document = PublishedDocuments::zones()[$key] ?? null;
        }

        return is_array($document) ? $document : ZoneSeeds::of($key);
    }

    private static function context(string $key, bool $editing): SectionContext
    {
        return new SectionContext(
            $editing ? SectionContext::MODE_PREVIEW : SectionContext::MODE_PUBLIC,
            // A shared draft has no address: the live fragment would answer with the published block.
            document: self::shared() ? null : 'zone/' . $key,
        );
    }

    private static function frame(string $key): mixed
    {
        try {
            return function_exists('frame') ? frame($key) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function remember(string $key): void
    {
        $request = request();
        $seen = self::rendered();

        if (!in_array($key, $seen, true)) {
            $seen[] = $key;
            $request->attributes->set(self::REQUEST_ATTRIBUTE, $seen);
        }
    }

    private static function wrap(string $key, string $html): string
    {
        return '<div class="fs-zone" data-fs-zone="' . htmlspecialchars($key, ENT_QUOTES) . '">' . $html . '</div>';
    }
}
