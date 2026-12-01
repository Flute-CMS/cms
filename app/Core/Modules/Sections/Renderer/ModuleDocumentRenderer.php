<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Renderer;

use Flute\Core\Database\Entities\SectionZone;
use Flute\Core\Modules\Sections\Sections\ModuleDocuments;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Services\PublishedDocuments;

final class ModuleDocumentRenderer
{
    public function __construct(
        private readonly SectionRenderer $renderer,
    ) {
    }

    public function render(string $owner): string
    {
        if (!ModuleDocuments::enabled($owner)) {
            return '';
        }

        $editor = ZoneRenderer::editor();
        $editing = ZoneRenderer::editing();

        if ($editor) {
            self::remember(ModuleDocuments::key($owner));
        }

        $html = $this->renderer->render(
            $this->document($owner, $editing),
            new SectionContext($editing ? SectionContext::MODE_PREVIEW : SectionContext::MODE_PUBLIC),
        );

        return $editor ? self::wrap($owner, $html) : $html;
    }

    private function document(string $owner, bool $editing): array
    {
        $key = ModuleDocuments::key($owner);

        if ($editing || ZoneRenderer::shared()) {
            $zone = SectionZone::query()->where('key', $key)->fetchOne();
            $document = $zone instanceof SectionZone ? $zone->draft : null;
        } else {
            $document = PublishedDocuments::zones()[$key] ?? null;
        }
        $seed = (array) ModuleDocuments::seed($owner);

        if (!is_array($document)) {
            return $seed;
        }

        if (!self::holdsMain($owner, $document)) {
            $document['sections'] = array_merge(
                is_array($seed['sections'] ?? null) ? $seed['sections'] : [],
                is_array($document['sections'] ?? null) ? $document['sections'] : [],
            );
        }

        return $document;
    }

    private static function holdsMain(string $owner, array $document): bool
    {
        $main = ModuleDocuments::mainType($owner);

        foreach (is_array($document['sections'] ?? null) ? $document['sections'] : [] as $entry) {
            if (is_array($entry) && ( $entry['type'] ?? null ) === $main) {
                return true;
            }
        }

        return false;
    }

    private static function remember(string $key): void
    {
        $request = request();
        $seen = ZoneRenderer::rendered();

        if (!in_array($key, $seen, true)) {
            $seen[] = $key;
            $request->attributes->set(ZoneRenderer::REQUEST_ATTRIBUTE, $seen);
        }
    }

    private static function wrap(string $owner, string $html): string
    {
        $key = htmlspecialchars(ModuleDocuments::key($owner), ENT_QUOTES);

        return '<div class="fs-zone fs-doc" data-fs-zone="' . $key . '">' . $html . '</div>';
    }
}
