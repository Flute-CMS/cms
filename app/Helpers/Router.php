<?php

use Flute\Core\Router\ActiveRouter\ActiveRouter;
use Flute\Core\Router\Router;
use Illuminate\Support\Str;

if (!function_exists('route')) {
    function route(string $name, array $parameters = []): string
    {
        return router()->url($name, $parameters);
    }
}

if (!function_exists('router')) {
    function router(): Router
    {
        return app(Router::class);
    }
}

if (!function_exists('active_router')) {
    function active_router(): ActiveRouter
    {
        return app(ActiveRouter::class);
    }
}

if (!function_exists('controller_name')) {
    /** @deprecated Unused by the engine; kept for third-party modules. */
    function controller_name(
        ?string $separator = null,
        bool $includeNamespace = true,
        string $trimNamespace = 'App\Http\Controllers\\',
    ): ?string {
        $callback = active_router()->currentCallback();

        if ($callback === null) {
            return null;
        }

        $controller = $callback[0];

        if (str_starts_with($controller, $trimNamespace)) {
            $controller = substr($controller, strlen($trimNamespace));
        }

        if (str_ends_with($controller, 'Controller')) {
            $controller = substr($controller, 0, -strlen('Controller'));
        }

        $controller = str_replace('_', $separator ?? ' ', Str::snake($controller));
        $lastSeparator = strrpos($controller, '\\');

        if ($includeNamespace) {
            $controller = str_replace('\\', '', $controller);
        } elseif ($lastSeparator !== false) {
            $controller = substr($controller, $lastSeparator + 1);
        }

        return trim($controller);
    }
}

if (!function_exists('action_name')) {
    /** @deprecated Unused by the engine; kept for third-party modules. */
    function action_name(bool $removeHttpMethod = true): ?string
    {
        $action = active_router()->currentCallback()[1] ?? null;

        if ($action === null) {
            return null;
        }

        if ($removeHttpMethod) {
            $action = preg_replace('/^(get|post|patch|put|delete)_/', '', $action) ?? $action;
        }

        return Str::snake($action, '-');
    }
}

if (!function_exists('active')) {
    function active(
        string|array|null $routes = null,
        ?string $class = null,
        ?string $fallbackClass = null,
    ): ActiveRouter|string|null {
        if (is_null($routes)) {
            return active_router();
        }

        $routes = is_array($routes) ? $routes : [$routes];

        return active_router()->active($routes, $class, $fallbackClass);
    }
}

if (!function_exists('is_active')) {
    function is_active(string|array $routes): bool
    {
        $routes = is_array($routes) ? $routes : func_get_args();

        return active_router()->isActive($routes);
    }
}
