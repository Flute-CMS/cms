<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Support;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\View\AnonymousComponent;
use Illuminate\View\Compilers\ComponentTagCompiler;
use Illuminate\View\Component as ViewComponent;

class Blade
{
    /** @var array<string, array{0: class-string, 1: ?string}> */
    private static array $components = [];

    private static ComponentTagCompiler $compiler;

    /**
     * @param mixed  $data
     *
     * @throws \Illuminate\Contracts\Container\BindingResolutionException
     */
    public static function renderComponent(string $class, $data): ?string
    {
        $component = static::resolveComponent($class, (array) $data);

        if (!$component->shouldRender()) {
            return null;
        }

        $view = $component->resolveView();

        if ($view instanceof Closure) {
            $view = $view($component->data());

            return view($view)->render();
        }

        if ($view instanceof View) {
            return $view->with($component->data())->render();
        }

        if ($view instanceof Htmlable) {
            return $view->toHtml();
        }

        return view($view)->with($component->data())->render();
    }

    /**
     * @throws \Illuminate\Contracts\Container\BindingResolutionException
     */
    public static function resolveComponent(string $component, array $data): ViewComponent
    {
        [$class, $view] = static::componentInfo($component);

        if ($view !== null) {
            $data = ['view' => $view, 'data' => $data];
        }

        return app()->make($class, $data);
    }

    /**
     * @return array{0: class-string, 1: ?string} class + optional anonymous-component view
     */
    public static function componentInfo(string $component): array
    {
        return self::$components[$component] ??= self::detectComponentInfo($component);
    }

    /**
     * @return array{0: class-string, 1: ?string}
     */
    private static function detectComponentInfo(string $component): array
    {
        if (is_subclass_of($component, ViewComponent::class)) {
            return [$component, null];
        }

        $view = self::compiler()->componentClass($component);

        return is_subclass_of($view, ViewComponent::class) ? [$view, null] : [AnonymousComponent::class, $view];
    }

    private static function compiler(): ComponentTagCompiler
    {
        $compiler = template()->getBlade()->compiler();

        return self::$compiler ??= new ComponentTagCompiler(
            $compiler->getClassComponentAliases(),
            $compiler->getClassComponentNamespaces(),
            $compiler,
        );
    }
}
