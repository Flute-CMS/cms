<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skeleton;

use Flute\Core\Modules\Auth\Providers\AuthServiceProvider;
use Flute\Core\Modules\Sections\Renderer\ZoneRenderer;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Freeform\FreeformIcons;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteView;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Arr;

/**
 * Paints the stored site template for <body> through the block-override pipeline. Anything wrong
 * (no contract, a stale entry, a part that throws) answers null: the theme's Blade default renders.
 */
final class SkeletonRenderer
{
    public const PARAM = 'studio_skeleton';

    public const SCOPE = ':root body[data-fs-skeleton]';

    /** @var array<string, string> cleaned templates by template + contract */
    private static array $cleaned = [];

    /** @param \Closure(string $theme): ?array{template: string, css: string, label: string} $entry */
    public function __construct(
        private readonly FrameSchema $frame,
        private readonly \Closure $entry,
        private readonly ?SkeletonHealth $health = null,
    ) {
    }

    /**
     * Markup for <body>, or null = render the theme's Blade default.
     *
     * @param array<string, mixed> $vars the layout's defined variables, passed on to theme parts like @include does
     */
    public function render(Factory $env, array $vars): ?string
    {
        try {
            $spec = $this->bypassed() ? null : $this->frame->skeleton();

            if ($spec === null) {
                return null;
            }

            // A child theme that inherits the contract shows its parent's template until it gets its own.
            $entry =
                ( $this->entry )($spec->theme)
                ?? ( $spec->owner !== '' && $spec->owner !== $spec->theme ? ( $this->entry )($spec->owner) : null );

            if ($entry === null) {
                return null;
            }

            if (count(self::$cleaned) > 50) {
                self::$cleaned = []; // ponytail: whole-memo reset in long-running workers; an LRU if it ever shows up in profiles
            }

            $clean =
                self::$cleaned[md5(
                    $entry['template'] . '|' . implode(',', $spec->attributes()),
                )] ??= ComponentMarkup::clean($entry['template'], $spec->attributes());

            if (SkeletonContract::problem($clean, $spec) !== null) {
                return $this->fell('contract');
            }

            $placed = SkeletonContract::placed($clean);
            $html = $this->paint($env, $spec, $clean, $vars);

            foreach (SkeletonContract::kept($placed, $spec, $clean) as $name) {
                $html .= $this->part($env, $spec, $name, $vars);
            }

            $this->health?->ok();

            return $this->styles($entry['css']) . $html;
        } catch (\Throwable $e) {
            logs('templates')->warning('studio.skeleton_fallback: ' . $e->getMessage());

            return $this->fell('throw');
        }
    }

    /** Canvas only: each placed part is wrapped so the editor can find and select it. */
    public static function slotted(): bool
    {
        try {
            if (!user()->isLoggedIn() || !user()->can(ZoneRenderer::PERMISSION)) {
                return false;
            }

            $request = request();

            return (
                $request->query->get(ZoneRenderer::PARAM) === StudioInjector::CANVAS
                || $request->headers->get(StudioInjector::HEADER) === StudioInjector::CANVAS
            );
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Parts are swapped in for tokens after the template went through fill/safeUrls/icons: theme Blade
     * output is trusted and must not be rewritten as if it were template data.
     */
    private function paint(Factory $env, SkeletonSpec $spec, string $clean, array $vars): string
    {
        $placeable = $spec->placeable();
        $nonce = bin2hex(random_bytes(6));
        $tokens = [];

        $marked = (string) preg_replace_callback(
            SkeletonContract::PART,
            function (array $m) use ($env, $spec, $vars, $placeable, $nonce, &$tokens): string {
                $token = '<!--fs-part-' . $nonce . '-' . $m[1] . '-->';

                // A name the theme does not offer, or placed again, renders nothing (the store refuses both).
                if (!in_array($m[1], $placeable, true) || isset($tokens[$token])) {
                    return '';
                }

                $tokens[$token] = $this->part($env, $spec, $m[1], $vars);

                return $token;
            },
            $clean,
        );

        $html = FreeformIcons::render(ComponentMarkup::dropEmptyImages(ComponentMarkup::safeUrls(ComponentMarkup::fill(
            $marked,
            $this->model(),
        ))));

        return strtr($html, $tokens);
    }

    private function part(Factory $env, SkeletonSpec $spec, string $name, array $vars): string
    {
        if (str_starts_with($name, 'zone:')) {
            [, $zone, $region] = explode(':', $name, 3) + [2 => ''];
            $regions = section_zone_regions($zone, SkeletonSpec::REGIONS);
            $html = $region === ''
                ? implode('', array_map(static fn(string $r): string => $regions[$r] ?? '', SkeletonSpec::REGIONS))
                : $regions[$region] ?? '';
        } else {
            // What @include compiles to: a nested render, so the layout's sections and stacks stay shared.
            $html = $env->make(
                $spec->parts[$name]['view'],
                Arr::except($vars, ['__data', '__path', '__env']),
            )->render();
        }

        return self::slotted()
            ? '<div data-fs-slot="'
            . htmlspecialchars($name, ENT_QUOTES)
            . '" style="display:contents">'
            . $html
            . '</div>'
            : $html;
    }

    /**
     * @param array<string, mixed>|null $frame the frame values to print instead of what this request renders with
     * @return array<string, mixed> the scalars a template may branch on, with the current values
     */
    public function model(?array $frame = null): array
    {
        $model = [
            'is_guest' => !user()->isLoggedIn(),
            'is_admin' => user()->can('admin'),
            'site_name' => site_brand()['name'],
            'home_url' => (string) url('/'),
        ];

        // Through frame(): published for visitors, the draft only inside Studio.
        foreach ($this->frame->current() as $key => $field) {
            $value = $frame === null ? frame($key) : $frame[$key] ?? null;
            $model['frame_' . strtr($key, ['.' => '_', '-' => '_'])] = $field['type'] === FrameSchema::TOGGLE
                ? ( $value === true ? 'on' : '' )
                : ( is_scalar($value) ? (string) $value : '' );
        }

        return $model;
    }

    private function styles(string $css): string
    {
        if (trim($css) === '') {
            return '<style data-fs-skeleton-css></style>';
        }

        // rendered() answers a cache outage itself: it must not reach render()'s catch, which SkeletonHealth counts.
        $scoped = CustomCssSanitizer::rendered($css, CustomCssSanitizer::MAX_SITE, self::SCOPE, self::published());

        return '<style data-fs-skeleton-css>' . $scoped . '</style>';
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

    private function bypassed(): bool
    {
        $request = request();

        if ($request->htmx()->omitsLayoutShell()) {
            return true;
        }

        if ($request->query->get(self::PARAM) === 'off' && user()->can('sections.theme')) {
            return true;
        }

        return AuthServiceProvider::isPage($request->getPathInfo());
    }

    private function fell(string $why): null
    {
        $this->health?->fallback($why);

        return null;
    }
}
