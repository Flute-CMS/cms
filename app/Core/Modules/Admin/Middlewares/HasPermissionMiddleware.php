<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Admin\Middlewares;

use Closure;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;

class HasPermissionMiddleware extends BaseMiddleware
{
    public static function permission(mixed $permission): array
    {
        if (is_array($permission)) {
            return array_values(array_unique(array_filter(
                $permission,
                static fn(mixed $value): bool => is_string($value) && trim($value) !== '',
            )));
        }

        return is_string($permission) && trim($permission) !== '' ? [$permission] : [];
    }

    public function handle(
        FluteRequest $request,
        Closure $next,
        mixed ...$args,
    ): \Symfony\Component\HttpFoundation\Response {
        $permissions = array_values(array_unique(array_filter(
            $args,
            static fn(mixed $value): bool => is_string($value) && trim($value) !== '',
        )));

        if (user()->can('admin.boss')) {
            return $next($request);
        }

        foreach ($permissions as $permission) {
            abort_unless(user()->can($permission), 403, __('def.no_access'));
        }

        return $next($request);
    }
}
