<?php

declare(strict_types = 1);

namespace Flute\Core\Wire;

use Flute\Admin\UI\PageContext;

/**
 * Builds a {@see PageContext} from the live PUBLIC request.
 *
 * Route params (trusted identity) come from the Symfony route, never the body; kept apart from the admin facade.
 */
final class WireContext
{
    public static function fromRequest(): PageContext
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

        // Symfony prefixes framework route attributes with '_' (e.g. _route,
        // _controller); keep only the public, caller-meaningful route params.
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
