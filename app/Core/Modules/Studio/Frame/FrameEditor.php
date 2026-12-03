<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Frame;

use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Renderer\ZoneRenderer;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Runtime\RequestMark;

/**
 * The `frame` layer: each theme's own settings plus the site brand (FrameSchema::BRAND), shaped by {@see FrameLayer}.
 * A request renders its theme's saved values, then that theme's theme.json defaults (along `extends`).
 * `$theme` null = the theme this request renders. Writes validate against that theme's schema; reads never throw.
 */
final class FrameEditor
{
    public const LAYER = 'frame';

    public const BRAND_FIELDS = ['logo_dark', 'logo_light', 'name', 'show_name'];

    public const NAME_MAX = 60;

    /** @var array<string, mixed>|null */
    private ?array $values = null;

    /** @var array{logo: array{dark: string, light: string}, name: string, showName: bool}|null */
    private ?array $brand = null;

    private readonly RequestMark $request;

    public function __construct(
        private readonly SiteLayers $layers,
        private readonly SiteView $view,
        private readonly FrameSchema $schema,
    ) {
        $this->request = new RequestMark();
    }

    /** What was resolved for one request (draft or live) is not the next request's answer. */
    private function fresh(): void
    {
        if ($this->request->changed()) {
            $this->values = null;
            $this->brand = null;
        }
    }

    /**
     * @throws \InvalidArgumentException
     * @throws StaleRevisionException
     */
    public function set(string $key, mixed $value, int $expectedRevision, ?string $theme = null): int
    {
        $theme ??= $this->schema->theme();
        $field = $this->schema->for($theme)[$key] ?? throw new \InvalidArgumentException("Unknown frame key '{$key}'");
        $draft = $this->draft();
        $values = FrameLayer::slice($draft, $theme, $this->schema->active());
        $values[$key] = FrameSchema::clean($field, $value);

        return $this->layers->write(self::LAYER, $this->with($draft, $theme, $values), $expectedRevision);
    }

    /**
     * @throws \InvalidArgumentException
     * @throws StaleRevisionException
     */
    public function setBrand(string $field, mixed $value, int $expectedRevision): int
    {
        $draft = $this->draft();
        $brand = is_array($draft[FrameSchema::BRAND] ?? null) ? $draft[FrameSchema::BRAND] : [];
        $brand[$field] = self::brandValue($field, $value);
        $draft[FrameSchema::BRAND] = $brand;

        return $this->layers->write(self::LAYER, $draft, $expectedRevision);
    }

    /**
     * Several settings as one revision of the layer ({@see SiteLayers::once()}).
     *
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    public function once(\Closure $work): mixed
    {
        return $this->layers->once(self::LAYER, $work);
    }

    /** Null drops the theme's own frame (its theme.json defaults apply again); other themes and the brand stay. */
    public function reset(?string $key, int $expectedRevision, ?string $theme = null): int
    {
        $theme ??= $this->schema->theme();
        $draft = $this->draft();
        $values = $key === null ? [] : FrameLayer::slice($draft, $theme, $this->schema->active());
        unset($values[(string) $key]);

        return $this->layers->write(self::LAYER, $this->with($draft, $theme, $values), $expectedRevision);
    }

    /**
     * `own` = the theme has values of its own in the draft (a reset has something to take back).
     *
     * @return array{revision: int, dirty: bool, theme: string, name: string, own: bool, schema: array, values: array<string, mixed>, brand: array}
     */
    public function state(?string $theme = null): array
    {
        $theme ??= $this->schema->theme();
        $row = $this->layers->get(self::LAYER);
        $schema = $this->schema->for($theme);
        $draft = $this->draft();
        $own = FrameLayer::slice($draft, $theme, $this->schema->active());

        return [
            'revision' => $row['revision'],
            'dirty' => $row['revision'] !== $row['publishedRevision'],
            'theme' => $theme,
            'name' => $this->schema->name($theme),
            'own' => $own !== [],
            'schema' => $schema,
            'values' => self::resolve($schema, $own),
            'brand' => is_array($draft[FrameSchema::BRAND] ?? null) ? $draft[FrameSchema::BRAND] : [],
        ];
    }

    /** What the page renders with right now: published, or the draft inside Studio. */
    public function get(string $key): mixed
    {
        $this->fresh();

        if ($this->values === null) {
            try {
                $theme = $this->schema->theme();
                $layer = $this->view->current()->layer(self::LAYER);
                $values = FrameLayer::slice(
                    $layer,
                    $theme,
                    FrameLayer::legacy($layer) ? $this->schema->active() : $theme,
                );
                // One Studio view may show other frame settings (?studio_frame) without touching the draft.
                $values = array_merge($values, \Flute\Core\Theme\ThemePreview::frame());
                // The palette previews every frame block in the theme's own arrangement, whatever this site picked.
                $values = self::palette() ? [] : $values;
                $this->values = self::resolve($this->schema->for($theme), $values);
            } catch (\Throwable $e) {
                logs()->warning('Studio frame fell back to nothing: ' . $e->getMessage());
                $this->values = [];
            }
        }

        return $this->values[$key] ?? null;
    }

    private static function palette(): bool
    {
        return (
            StudioInjector::modeOf(StudioInjector::requested()) === StudioInjector::PALETTE
            && ZoneRenderer::editor()
        );
    }

    /** @return array{logo: array{dark: string, light: string}, name: string, showName: bool} */
    public function brand(): array
    {
        $this->fresh();

        if ($this->brand !== null) {
            return $this->brand;
        }

        $fallback = [
            'logo' => (string) config('app.logo'),
            'logoLight' => (string) config('app.logo_light', config('app.logo')),
            'name' => (string) config('app.name'),
        ];

        try {
            $layer = $this->view->current()->layer(self::LAYER);
        } catch (\Throwable) {
            $layer = [];
        }

        $brand = self::brandOf($layer, $fallback);

        return $this->brand = $brand + ['logoSize' => array_map(self::logoSize(...), $brand['logo'])];
    }

    /**
     * Reserves the logo's box before it loads; null for a remote or unreadable file.
     *
     * @return array{0: int, 1: int}|null
     */
    private static function logoSize(string $logo): ?array
    {
        $path = parse_url($logo, PHP_URL_HOST) === null && function_exists('public_path')
            ? public_path(ltrim((string) parse_url($logo, PHP_URL_PATH), '/'))
            : '';
        if ($path === '' || !is_file($path)) {
            return null;
        }

        $size = \Flute\Core\Support\Media\ImageFile::size($path, strtolower(pathinfo($path, PATHINFO_EXTENSION)));

        return $size[0] > 0 && $size[1] > 0 ? $size : null;
    }

    /**
     * Every declared key, with the stored value when it still passes the
     * schema (a theme update may have narrowed the options) or the default.
     *
     * @param array<string, array<string, mixed>> $schema
     * @return array<string, mixed>
     */
    public static function resolve(array $schema, array|string $layer): array
    {
        $stored = is_array($layer) ? $layer : [];
        $values = [];

        foreach ($schema as $key => $field) {
            try {
                $values[$key] = array_key_exists($key, $stored)
                    ? FrameSchema::clean($field, $stored[$key])
                    : $field['default'];
            } catch (\InvalidArgumentException) {
                $values[$key] = $field['default'];
            }
        }

        return $values;
    }

    /**
     * @param array{logo: string, logoLight: string, name: string} $fallback site settings
     * @return array{logo: array{dark: string, light: string}, name: string, showName: bool}
     */
    public static function brandOf(array|string $layer, array $fallback): array
    {
        $stored = is_array($layer) && is_array($layer[FrameSchema::BRAND] ?? null) ? $layer[FrameSchema::BRAND] : [];
        $brand = [];

        foreach (self::BRAND_FIELDS as $field) {
            try {
                $brand[$field] = self::brandValue($field, $stored[$field] ?? null);
            } catch (\InvalidArgumentException) {
                $brand[$field] = null;
            }
        }

        $dark = is_string($brand['logo_dark']) && self::stored($brand['logo_dark']) ? $brand['logo_dark'] : null;
        $light = is_string($brand['logo_light']) && self::stored($brand['logo_light']) ? $brand['logo_light'] : $dark;
        $name = is_string($brand['name']) && $brand['name'] !== '' ? $brand['name'] : $fallback['name'];

        return [
            'logo' => ['dark' => $dark ?? $fallback['logo'], 'light' => $light ?? $fallback['logoLight']],
            'name' => $name,
            'showName' => $brand['show_name'] === true,
        ];
    }

    /** A logo picked from the library and deleted there since is not shown as a broken picture: the site's own stands in. */
    private static function stored(string $logo): bool
    {
        if ($logo === '' || parse_url($logo, PHP_URL_HOST) !== null || !function_exists('public_path')) {
            return $logo !== '';
        }

        return is_file(public_path(ltrim((string) parse_url($logo, PHP_URL_PATH), '/')));
    }

    /** @throws \InvalidArgumentException */
    private static function brandValue(string $field, mixed $value): string|bool
    {
        return match ($field) {
            'logo_dark', 'logo_light' => (string) FrameSchema::clean(['type' => FrameSchema::MEDIA], $value ?? ''),
            'show_name' => FrameSchema::clean(['type' => FrameSchema::TOGGLE], $value ?? false) === true,
            'name' => self::name($value ?? ''),
            default => throw new \InvalidArgumentException("Unknown brand field '{$field}'"),
        };
    }

    private static function name(mixed $value): string
    {
        if (!is_string($value)) {
            throw new \InvalidArgumentException('Brand name must be text');
        }

        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $value));
        $clean = (string) preg_replace('/\s+/u', ' ', $clean);

        if (mb_strlen($clean) > self::NAME_MAX) {
            throw new \InvalidArgumentException('Brand name is too long');
        }

        return $clean;
    }

    private function draft(): array
    {
        $draft = $this->layers->get(self::LAYER)['draft'];

        return is_array($draft) ? $draft : [];
    }

    /** @param array<string, mixed> $values */
    private function with(array $draft, string $theme, array $values): array
    {
        return FrameLayer::with($draft, $theme, $values, $this->schema->active());
    }
}
