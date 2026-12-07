<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

use Flute\Admin\UI\Action\ActionExecutor;
use Flute\Admin\UI\Events\EventSerializer;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\ElevationClass;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Http\WriteGuard;

/**
 * Facade over the foundation services and the Flute container; keeps the global dependencies in one place.
 */
final class AdminUI
{
    public static function renderer(): ComponentRenderer
    {
        return new ComponentRenderer();
    }

    public static function events(): EventSerializer
    {
        return new EventSerializer();
    }

    /**
     * Action executor whose class handlers resolve through the DI container; the foundation default applies without one.
     */
    public static function executor(): ActionExecutor
    {
        if (!function_exists('app')) {
            return new ActionExecutor();
        }

        return new ActionExecutor(
            static function (string $class): callable {
                $instance = app($class);
                if (!is_callable($instance)) {
                    throw new \RuntimeException(sprintf('Action handler %s is not invokable.', $class));
                }

                return $instance;
            },
            static function (
                ?string $reason = null,
                ElevationClass $class = ElevationClass::Strict,
                ?int $account = null,
            ): void {
                app(ElevationService::class)->requireElevated($reason, $class, $account);
            },
            // Per-record gate for actions that opt in; a policy wins over the string permission. Throws 403 on deny.
            static function (object $record, string $ability, ?string $fallback): void {
                app(AdminAuthorization::class)->authorizeRecord($record, $ability, $fallback);
            },
            writeGuard: app(WriteGuard::class),
        );
    }

    /**
     * Route params come from the request attributes (trusted identity, never the body).
     */
    public static function context(): PageContext
    {
        $input = [];
        $routeParams = [];
        $files = [];

        if (function_exists('request')) {
            $request = request();

            $input = self::stringKeyArray($request->all());
            $routeParams = self::routeParams($request);
            $files = self::stringKeyArray($request->files->all());
        }

        $authorizer = static fn(array $permissions): bool => function_exists('user') && user()->can($permissions);

        return new PageContext($input, $routeParams, $authorizer, $files);
    }

    /**
     * @return array<string, mixed>
     */
    private static function routeParams(object $request): array
    {
        if (!isset($request->attributes) || !is_object($request->attributes)) {
            return [];
        }

        $attributes = $request->attributes;
        if (!method_exists($attributes, 'all')) {
            return [];
        }

        $all = self::stringKeyArray($attributes->all());

        // Route attributes are prefixed with '_' by Symfony (e.g. _route,
        // _controller); keep only public, scalar-ish route params.
        $params = [];
        foreach ($all as $key => $value) {
            if (is_string($key) && $key !== '' && $key[0] !== '_') {
                $params[$key] = $value;
            }
        }

        return $params;
    }

    /**
     * @return array<string, mixed>
     */
    private static function stringKeyArray(mixed $input): array
    {
        if (!is_array($input)) {
            return [];
        }

        $result = [];
        foreach ($input as $key => $value) {
            if (is_string($key)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
