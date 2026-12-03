<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Overrides;

use Flute\Core\Modules\Sections\Renderer\BlockOverrides;
use Flute\Core\Modules\Sections\Renderer\NodeStyle;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Components\ComponentBehaviours;
use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Core\Modules\Studio\Freeform\FreeformIcons;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;

/**
 * Renders the `blocks` layer. A stored template is cleaned again on every render
 * (a layer restored from a version or the journal never went through the store).
 */
final class BlockOverrideRenderer implements BlockOverrides
{
    /** @var \Closure(): array what this request shows */
    private \Closure $layer;

    /** @var \Closure(): array every fork that exists, draft or published */
    private \Closure $all;

    /** @var array<string, string> cleaned templates by template + contract */
    private static array $cleaned = [];

    /**
     * @param (\Closure(): array)|null $layer default: SiteView (draft in Studio, else published)
     * @param (\Closure(): array)|null $all default: `$layer` when given, else draft over published
     */
    public function __construct(?\Closure $layer = null, ?\Closure $all = null)
    {
        $this->layer = $layer ?? static function (): array {
            try {
                $value = app(SiteView::class)->current()->layer(BlockOverrideStore::LAYER);
            } catch (\Throwable) {
                return [];
            }

            return is_array($value) ? $value : [];
        };

        $this->all =
            $all ?? $layer ?? static function (): array {
                $row = app(SiteLayers::class)->get(BlockOverrideStore::LAYER);

                return array_merge(
                    is_array($row['published']) ? $row['published'] : [],
                    is_array($row['draft']) ? $row['draft'] : [],
                );
            };
    }

    public function covers(string $type, string $variant): bool
    {
        $entries = self::entries(( $this->layer )());

        return isset($entries[$type . '@' . $variant]) || isset($entries[$type]);
    }

    public function render(string $type, string $variant, array $model, array $parts, BlockContract $contract): ?string
    {
        $entries = self::entries(( $this->layer )());
        $entry = $entries[$type . '@' . $variant] ?? $entries[$type] ?? null;

        if ($entry === null) {
            return null;
        }

        return self::paint($entry['template'], $model, $parts, $contract);
    }

    /**
     * A template in the ComponentMarkup format painted with its model — the one pipeline for forks and for
     * modules whose blocks render their own default template. Null = a required contract hook is missing
     * (a template that lost its hooks would break the block's JS: the caller shows the Blade view).
     */
    public static function paint(string $template, array $model, array $parts, BlockContract $contract): ?string
    {
        $memo = md5($template . '|' . implode(',', $contract->attributes()));

        if (count(self::$cleaned) > 200) {
            self::$cleaned = []; // ponytail: whole-memo reset in long-running workers; an LRU if it ever shows up in profiles
        }

        $clean = self::$cleaned[$memo] ??= ComponentMarkup::clean($template, $contract->attributes());

        if ($contract->missing($clean) !== []) {
            return null;
        }

        $html = FreeformIcons::render(ComponentMarkup::dropEmptyImages(ComponentMarkup::safeUrls(ComponentMarkup::fill(
            $clean,
            $model,
            $parts,
        ))));

        return str_contains($html, 'data-lx-') ? $html . ComponentBehaviours::assets() : $html;
    }

    public function styles(string $type): string
    {
        $sheets = [];

        foreach (self::entries(( $this->layer )()) as $key => $entry) {
            if ($entry['css'] === '' || $key !== $type && !str_starts_with($key, $type . '@')) {
                continue;
            }

            $scope = $key === $type
                ? '[data-fs-block="' . $type . '"]' . NodeStyle::RANK
                : '[data-fs-block="'
                . $type
                . '"].fs-v-'
                . substr($key, strlen($type) + 1)
                . str_repeat(NodeStyle::RANK, 2);
            $sheets[$scope] = $entry['css'];
        }

        $css = $sheets === [] ? '' : self::scoped($sheets);

        return $css === ''
            ? ''
            : '<style data-fs-override="' . htmlspecialchars($type, ENT_QUOTES) . '">' . $css . '</style>';
    }

    /** @param array<string, string> $sheets selector scope => stored css */
    private static function scoped(array $sheets): string
    {
        $memo = self::published();
        $css = '';

        foreach ($sheets as $scope => $sheet) {
            $css .= CustomCssSanitizer::rendered($sheet, BlockOverrideStore::MAX_CSS, (string) $scope, $memo);
        }

        return $css;
    }

    /** Only the live site's CSS is remembered: a draft changes on every edit in the canvas. */
    private static function published(): bool
    {
        try {
            return app(SiteView::class)->current() instanceof PublishedSite;
        } catch (\Throwable) {
            return false;
        }
    }

    public function knows(string $type, string $variant): bool
    {
        try {
            return isset(self::entries(( $this->all )())[$type . '@' . $variant]);
        } catch (\Throwable) {
            return false;
        }
    }

    public function variants(string $type): array
    {
        $out = [];

        foreach (self::entries(( $this->all )()) as $key => $entry) {
            if (str_starts_with($key, $type . '@')) {
                $name = substr($key, strlen($type) + 1);
                $out[$name] = $entry['label'] !== '' ? $entry['label'] : $name;
            }
        }

        return $out;
    }

    /** @return array<string, array{template: string, css: string, label: string}> */
    public static function entries(array $layer): array
    {
        $out = [];

        foreach ($layer as $key => $entry) {
            // Keys reach a CSS selector inside <style>; the layer can arrive without the store (journal, versions).
            if (
                is_string($key)
                && preg_match(BlockOverrideStore::KEY_PATTERN, $key) === 1
                && is_array($entry)
                && is_string($entry['template'] ?? null)
            ) {
                $out[$key] = [
                    'template' => $entry['template'],
                    'css' => is_string($entry['css'] ?? null) ? $entry['css'] : '',
                    'label' => is_string($entry['label'] ?? null) ? $entry['label'] : '',
                ];
            }
        }

        return $out;
    }
}
