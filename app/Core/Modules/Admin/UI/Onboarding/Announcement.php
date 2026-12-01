<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Onboarding;

/**
 * One admin announcement (welcome, what's new, page intro). Shown once per admin, at most one per page load; every text is a translation key.
 * A slide `image` is a public path without extension (`.avif` + `.webp` ship beside it); `shader` defaults to `warp`;
 * `tone` is accent|positive|caution|neutral. An action without `href` closes; an absolute `href` opens a new tab.
 */
final readonly class Announcement
{
    public const LAYOUT_MEDIA = 'media';

    public const LAYOUT_SPLIT = 'split';

    /** No media pane: each slide shows its `scenes`, small animated mock-ups with a caption. */
    public const LAYOUT_SCENES = 'scenes';

    /**
     * @param list<array{title: string, text: string, image?: string, shader?: string, tone?: string, features?: list<array{icon: string, title: string, text: string}>}> $slides
     * @param list<string> $routes admin paths it opens on (prefix match); empty = any admin page
     * @param string|null $since shown only once the engine is at least this version ("after updating to X")
     * @param array{label: string, href?: string}|null $primary
     * @param array{label: string, href?: string}|null $secondary
     */
    public function __construct(
        public string $id,
        public array $slides,
        public string $layout = self::LAYOUT_MEDIA,
        public string $permission = 'admin',
        public array $routes = [],
        public ?string $since = null,
        public ?array $primary = null,
        public ?array $secondary = null,
        public int $order = 100,
    ) {
    }

    public function matches(string $path, string $version): bool
    {
        if ($this->since !== null && version_compare($version, $this->since, '<')) {
            return false;
        }

        if ($this->routes === []) {
            return true;
        }

        $path = '/' . trim($path, '/');
        foreach ($this->routes as $route) {
            $route = '/' . trim($route, '/');
            if ($path === $route || str_starts_with($path, $route . '/')) {
                return true;
            }
        }

        return false;
    }
}
