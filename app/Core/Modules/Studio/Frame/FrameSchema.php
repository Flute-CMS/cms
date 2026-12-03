<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Frame;

use Flute\Core\Database\Entities\Theme;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Sections\Sections\ZoneSeeds;
use Flute\Core\Modules\Studio\Skeleton\SkeletonSpec;
use Flute\Core\Modules\Studio\Skin\SkinSchema;
use Flute\Core\Runtime\RequestMark;
use Flute\Core\Theme\ThemeManager;
use Flute\Core\Theme\ThemePreview;

/**
 * Frame settings and zone seeds a theme declares in theme.json.
 * Core knows value types, never keys: a key means whatever the theme says.
 */
final class FrameSchema
{
    /** Owner of the zones a theme declares in ZoneRegistry. */
    public const ZONE_OWNER = 'theme';

    public const TOGGLE = 'toggle';

    public const CHOICE = 'choice';

    public const MEDIA = 'media';

    public const LINK = 'link';

    public const COLOR_TOKEN = 'color-token';

    public const TYPES = [self::TOGGLE, self::CHOICE, self::MEDIA, self::LINK, self::COLOR_TOKEN];

    /** Core stores the site brand under this key of the frame layer. */
    public const BRAND = 'brand';

    private const KEY_PATTERN = '/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)*$/';

    /** Stored asset path only: external URLs hotlink and SVG can carry script. */
    private const MEDIA_PATTERN = '#^assets/[A-Za-z0-9_\-/\.]+\.(png|jpe?g|gif|webp)$#i';

    private const LINK_MAX = 2048;

    private const TRUE = [true, 1, '1', 'on', 'true'];

    private const FALSE = [false, 0, '0', 'off', 'false', ''];

    /** @var array<string, ?SkeletonSpec> */
    private array $skeletons = [];

    /** Built at boot in a worker: a theme file edited since is read again on the next request. */
    private readonly RequestMark $request;

    public function __construct(
        private readonly ThemeManager $themes,
    ) {
        $this->request = new RequestMark();
    }

    /** @return array<string, array{type: string, default: mixed, options?: list<int|string>, label?: mixed, labels?: array<string, mixed>, icons?: array<string, string>, when?: array<string, string|bool>}> */
    public function current(): array
    {
        return $this->for($this->themes->getCurrentTheme());
    }

    /** @return array<string, array{type: string, default: mixed, options?: list<int|string>, label?: mixed, labels?: array<string, mixed>, icons?: array<string, string>, when?: array<string, string|bool>}> */
    public function for(string $theme): array
    {
        return self::parse($this->inherited($theme));
    }

    /** The theme this request renders: the active one, or the one a Studio view previews. */
    public function theme(): string
    {
        return $this->themes->getCurrentTheme();
    }

    /** The theme visitors get, whatever this request previews. */
    public function active(): string
    {
        foreach ($this->themes->getAllThemes() as $theme) {
            if ($theme instanceof Theme && $theme->status === ThemeManager::ACTIVE && $theme->key !== '') {
                return $theme->key;
            }
        }

        return ThemeManager::DEFAULT_THEME;
    }

    /** @return list<string> option glyphs of every installed theme's frame (Studio switches the canvas theme without reloading) */
    public function icons(): array
    {
        $icons = [];

        foreach ($this->themes->getAllThemes() as $theme) {
            if ($theme instanceof Theme && $this->known($theme->key)) {
                foreach ($this->for($theme->key) as $field) {
                    $icons += array_flip(array_values($field['icons'] ?? []));
                }
            }
        }

        return array_keys($icons);
    }

    /** The theme a Studio view edits: the one its canvas names when that exists, else the active one. */
    public function edited(string $asked): string
    {
        return $asked !== '' && $this->known($asked) ? $asked : $this->active();
    }

    public function known(string $theme): bool
    {
        return preg_match(ThemePreview::KEY_PATTERN, $theme) === 1 && $this->themes->getThemeData($theme) !== null;
    }

    public function name(string $theme): string
    {
        $name = $this->themes->getThemeData($theme)['name'] ?? null;

        return is_string($name) && trim($name) !== '' ? $name : $theme;
    }

    /** @return array<string, array{selector: string, about: string}> the active theme's `layout` parts (LayoutMap) */
    public function layout(): array
    {
        return LayoutMap::parse($this->inherited($this->themes->getCurrentTheme()));
    }

    /** A theme's skeleton contract (the active theme by default); its template is read from the theme that declared it. */
    public function skeleton(?string $theme = null): ?SkeletonSpec
    {
        $theme ??= $this->themes->getCurrentTheme();

        if ($this->request->changed()) {
            $this->skeletons = [];
        }

        if (array_key_exists($theme, $this->skeletons)) {
            return $this->skeletons[$theme];
        }

        $manifest = $this->inherited($theme);
        $owner = $manifest['skeletonTheme'];

        return $this->skeletons[$theme] = $owner === ''
            ? null
            : SkeletonSpec::parse(
                $theme,
                $manifest,
                static function (string $relative) use ($owner): ?string {
                    $file = path('app/Themes/' . $owner . '/' . $relative);

                    return is_file($file) && filesize($file) <= SkeletonSpec::TEMPLATE_MAX
                        ? (string) file_get_contents($file)
                        : null;
                },
                self::locale(),
            );
    }

    /** The reader's language for theme notes; English where no app runs (a bare unit test). */
    private static function locale(): string
    {
        return function_exists('app') ? (string) app()->getLang() : 'en';
    }

    /**
     * A child theme (`extends`) keeps its parents' frame settings and zones unless it
     * redeclares a key — otherwise a new theme would drop the header/footer switches.
     *
     * `skeleton` is inherited whole: the nearest theme that declares it owns it.
     *
     * @return array{frame: array<array-key, mixed>, zones: array<array-key, mixed>, layout: array<array-key, mixed>, skeleton: ?array<array-key, mixed>, skeletonTheme: string}
     */
    private function inherited(string $theme): array
    {
        $manifest = ['frame' => [], 'zones' => [], 'layout' => [], 'skeleton' => null, 'skeletonTheme' => ''];

        foreach ($this->chain($theme) as $name) {
            $data = $this->themes->getThemeData($name) ?? [];
            $manifest['frame'] += is_array($data['frame'] ?? null) ? $data['frame'] : [];
            $manifest['zones'] += is_array($data['zones'] ?? null) ? $data['zones'] : [];
            $manifest['layout'] += is_array($data['layout'] ?? null) ? $data['layout'] : [];

            if ($manifest['skeleton'] === null && is_array($data['skeleton'] ?? null)) {
                $manifest['skeleton'] = $data['skeleton'];
                $manifest['skeletonTheme'] = $name;
            }
        }

        return $manifest;
    }

    /** @return list<string> the theme and its parents, nearest first */
    private function chain(string $theme): array
    {
        $chain = [];

        while ($theme !== '' && !in_array($theme, $chain, true)) {
            $chain[] = $theme;
            $data = $this->themes->getThemeData($theme) ?? [];
            $parent = $data['extends'] ?? $data['parent'] ?? '';
            $theme = is_string($parent) ? $parent : '';
        }

        return $chain;
    }

    /**
     * Fail-soft: a broken theme.json costs its zones, never the page.
     *
     * @mago-ignore analysis:mixed-method-access,mixed-assignment
     */
    public function registerZones(ZoneRegistry $zones): void
    {
        try {
            $theme = $this->themes->getCurrentTheme();
            $locale = (string) app()->getLang();

            $chain = $this->chain($theme);

            foreach (self::zones($this->inherited($theme)) as $key => $label) {
                $zones->register($key, self::text($label, $key, $locale), self::ZONE_OWNER);

                foreach ($chain as $name) {
                    $file = path('app/Themes/' . $name . '/zones/' . $key . '.json');

                    if (is_file($file)) {
                        ZoneSeeds::register($key, $file);
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            logs('templates')->warning('Theme zones skipped: ' . $e->getMessage());
        }
    }

    /**
     * A declaration the core cannot enforce (unknown type, no options, a
     * default outside its own rule) is dropped rather than half-honoured.
     *
     * @return array<string, array{type: string, default: mixed, options?: list<int|string>, label?: mixed, labels?: array<string, mixed>, icons?: array<string, string>, when?: array<string, string|bool>}>
     *
     * @mago-ignore analysis:mixed-assignment
     */
    public static function parse(array $manifest): array
    {
        $declared = $manifest['frame'] ?? null;
        $schema = [];

        if (!is_array($declared)) {
            return [];
        }

        foreach ($declared as $key => $entry) {
            if (
                !is_string($key)
                || $key === self::BRAND
                || preg_match(self::KEY_PATTERN, $key) !== 1
                || !is_array($entry)
            ) {
                continue;
            }

            $field = self::field($entry);

            if ($field !== null) {
                $schema[$key] = $field;
            }
        }

        return $schema;
    }

    /**
     * Section zones the theme offers (`"zones": {"footer.blocks": label}`), keyed `owner.name`.
     *
     * @return array<string, mixed>
     *
     * @mago-ignore analysis:mixed-assignment
     */
    public static function zones(array $manifest): array
    {
        $zones = [];

        foreach (is_array($manifest['zones'] ?? null) ? $manifest['zones'] : [] as $key => $label) {
            if (is_string($key) && preg_match('/^[a-z0-9]+(?:\.[a-z0-9-]+)+$/', $key) === 1) {
                $zones[$key] = $label;
            }
        }

        return $zones;
    }

    /**
     * The one place a raw value becomes a stored one.
     *
     * @throws \InvalidArgumentException
     */
    public static function clean(array $field, mixed $value): mixed
    {
        $clean = match ($field['type'] ?? null) {
            self::TOGGLE => self::toggle($value),
            self::CHOICE, self::COLOR_TOKEN => self::option(
                is_array($field['options'] ?? null) ? $field['options'] : [],
                $value,
            ),
            self::MEDIA => self::media($value),
            self::LINK => self::link($value),
            default => null,
        };

        if ($clean === null) {
            throw new \InvalidArgumentException('Value is outside the frame schema');
        }

        return $clean;
    }

    /**
     * Theme labels are plain text or a `{locale: text}` map; the key is the last resort.
     *
     * @mago-ignore analysis:mixed-assignment
     */
    public static function text(mixed $label, string $fallback, string $locale): string
    {
        if (is_array($label)) {
            $label = $label[$locale] ?? $label['en'] ?? reset($label);
        }

        return is_string($label) && trim($label) !== '' ? $label : $fallback;
    }

    /**
     * @return ?array{type: string, default: mixed, options?: list<int|string>, label?: mixed, labels?: array<string, mixed>, icons?: array<string, string>, when?: array<string, string|bool>}
     */
    private static function field(array $entry): ?array
    {
        $type = is_string($entry['type'] ?? null) ? $entry['type'] : '';

        if (!in_array($type, self::TYPES, true)) {
            return null;
        }

        $field = ['type' => $type, 'default' => null];

        if ($type === self::CHOICE || $type === self::COLOR_TOKEN) {
            [$options, $labels, $icons] = self::options($entry['options'] ?? null, $type);

            if ($options === []) {
                return null;
            }

            $field['options'] = $options;

            if ($labels !== []) {
                $field['labels'] = $labels;
            }

            if ($icons !== []) {
                $field['icons'] = $icons;
            }
        }

        if (isset($entry['label'])) {
            $field['label'] = $entry['label'];
        }

        // Shown only while another frame setting has this value: `"when": {"header.layout": "side"}`.
        $when = [];

        foreach (is_array($entry['when'] ?? null) ? $entry['when'] : [] as $other => $value) {
            if (is_string($other) && ( is_string($value) || is_bool($value) )) {
                $when[$other] = $value;
            }
        }

        if ($when !== []) {
            $field['when'] = $when;
        }

        try {
            $field['default'] = self::clean($field, $entry['default'] ?? $field['options'][0] ?? self::blank($type));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $field;
    }

    /**
     * An option may carry an `icon` (`tb.outline.layout-navbar`): the Style tab draws the choice as tiles when every option has one.
     *
     * @return array{0: list<int|string>, 1: array<string, mixed>, 2: array<string, string>}
     *
     * @mago-ignore analysis:mixed-assignment
     */
    private static function options(mixed $raw, string $type): array
    {
        $colors = [];

        foreach (SkinSchema::keys() as $token) {
            if (is_string($token) && SkinSchema::type($token) === SkinSchema::TYPE_COLOR) {
                $colors[] = $token;
            }
        }

        if ($type === self::COLOR_TOKEN && !is_array($raw)) {
            return [$colors, [], []];
        }

        $options = [];
        $labels = [];
        $icons = [];

        foreach (is_array($raw) ? $raw : [] as $option) {
            $value = is_array($option) ? $option['value'] ?? null : $option;

            if (!is_int($value) && !is_string($value) || in_array($value, $options, true)) {
                continue;
            }

            if ($type === self::COLOR_TOKEN && !in_array($value, $colors, true)) {
                continue;
            }

            $options[] = $value;

            if (is_array($option) && isset($option['label'])) {
                $labels[(string) $value] = $option['label'];
            }

            if (
                is_array($option)
                && is_string($option['icon'] ?? null)
                && preg_match('/^[a-z]+(?:\.[a-z0-9-]+)+$/', $option['icon']) === 1
            ) {
                $icons[(string) $value] = $option['icon'];
            }
        }

        return [$options, $labels, $icons];
    }

    private static function blank(string $type): mixed
    {
        return match ($type) {
            self::TOGGLE => false,
            self::MEDIA, self::LINK => '',
            default => null,
        };
    }

    private static function toggle(mixed $value): ?bool
    {
        if (in_array($value, self::TRUE, true)) {
            return true;
        }

        return in_array($value, self::FALSE, true) ? false : null;
    }

    /** @mago-ignore analysis:mixed-assignment */
    private static function option(array $options, mixed $value): int|string|null
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }

        foreach ($options as $option) {
            if (( is_int($option) || is_string($option) ) && (string) $option === (string) $value) {
                return $option;
            }
        }

        return null;
    }

    private static function media(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $path = ltrim(trim($value), '/');

        if ($path === '') {
            return '';
        }

        return !str_contains($path, '..') && preg_match(self::MEDIA_PATTERN, $path) === 1 ? $path : null;
    }

    private static function link(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $link = trim($value);

        if ($link === '') {
            return '';
        }

        if (strlen($link) > self::LINK_MAX || preg_match('/[\x00-\x20\x7F]/', $link) === 1) {
            return null;
        }

        if (str_starts_with($link, '/')) {
            return str_starts_with($link, '//') ? null : $link;
        }

        $scheme = strtolower((string) parse_url($link, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && filter_var($link, FILTER_VALIDATE_URL) !== false
            ? $link
            : null;
    }
}
