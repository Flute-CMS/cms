<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Flute\Core\Modules\Auth\Controllers\OwnerRecoveryController;
use Flute\Core\Modules\Auth\Wire\LoginWireSurface;
use Flute\Core\Modules\Auth\Wire\OwnerRecoverySurface;
use Flute\Core\Modules\Auth\Wire\PasswordResetSurface;
use Flute\Core\Modules\Auth\Wire\PasswordResetTokenSurface;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceMiddleware extends BaseMiddleware
{
    /** Wire surfaces staff need to get back in while the site is closed. */
    private const STAFF_AUTH_SURFACES = [
        LoginWireSurface::ID,
        PasswordResetSurface::ID,
        PasswordResetTokenSurface::ID,
        OwnerRecoverySurface::ID,
    ];

    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        if (!is_installed()) {
            return $next($request);
        }

        $path = $request->getPathInfo();

        if ($path === '/login' || $path === OwnerRecoveryController::PATH || str_starts_with($path, '/social/')) {
            return $next($request);
        }

        // The login modal posts to /wire, not /login: without this, staff who are
        // logged out cannot sign in to switch maintenance off again.
        if ($path === '/wire' && in_array($request->query->get('_surface'), self::STAFF_AUTH_SURFACES, true)) {
            return $next($request);
        }

        if (!config('app.maintenance_mode')) {
            return $next($request);
        }

        $allowedIps = config('app.maintenance_allowed_ips', []);
        if (!empty($allowedIps) && is_array($allowedIps) && in_array($request->getClientIp(), $allowedIps, true)) {
            return $next($request);
        }

        if ($request->hasAuthenticationCookie()) {
            if (user()->can('admin')) {
                return $next($request);
            }

            $allowedRoles = config('app.maintenance_allowed_roles', []);
            if (!empty($allowedRoles) && user()->isLoggedIn()) {
                foreach ($allowedRoles as $roleId) {
                    foreach (user()->getCurrentUser()->roles as $role) {
                        if ((int) $role->id === (int) $roleId) {
                            return $next($request);
                        }
                    }
                }
            }
        }

        if ($request->expectsJson() || $request->isAjax()) {
            return json([
                'error' => config('app.maintenance_message')
                    ? __(config('app.maintenance_message'))
                    : __('def.maintenance_mode'),
            ], 503);
        }

        $title = config('app.maintenance_title') ? __(config('app.maintenance_title')) : __('def.maintenance_mode');

        $message = config('app.maintenance_message') ? __(config('app.maintenance_message')) : '';

        $showTimer = (bool) config('app.maintenance_show_timer', false);
        $endTime = config('app.maintenance_end_time', '');

        return response()->view(
            'flute::pages.maintenance',
            [
                'title' => $title,
                'message' => $message,
                'showTimer' => $showTimer,
                'endTime' => $endTime,
            ],
            503,
        );
    }
}
