<?php

use Flute\Core\Template\Blade;
use Flute\Core\Template\Template;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\View\View;

if (!function_exists('template')) {
    function template(): Template
    {
        static $instance = null;

        if ($instance === null) {
            $instance = Template::getInitializedInstance() ?? app(Template::class);
        }

        return $instance;
    }
}

if (!function_exists('view')) {
    /**
     * @param string|null $view
     * @param \Illuminate\Contracts\Support\Arrayable|array $data
     * @return ($view is null ? \Flute\Core\Template\Blade : \Illuminate\View\View)
     */
    function view(?string $view = null, Arrayable|array $data = [], array $mergeData = []): Blade|View
    {
        if ($view === null) {
            return template()->getBlade();
        }

        return render($view, $data instanceof Arrayable ? $data->toArray() : $data, $mergeData);
    }
}

if (!function_exists('render')) {
    function render(string $path, array $data = [], array $mergeData = []): View
    {
        return template()->render($path, $data, $mergeData);
    }
}

if (!function_exists('theme_scheme')) {
    /** The only colour scheme the current theme paints, null when it paints both. */
    function theme_scheme(): ?string
    {
        return app(\Flute\Core\Theme\ThemeManager::class)->scheme();
    }
}

if (!function_exists('color_scheme')) {
    /** The scheme a page opens in: the theme's only one, else the visitor's choice where the site allows one, else the site default. */
    function color_scheme(): string
    {
        $default = (string) config('app.default_theme', 'dark');

        return (
            theme_scheme()
            ?? ( config('app.change_theme', true) ? (string) cookie()->get('theme', $default) : $default )
        );
    }
}
