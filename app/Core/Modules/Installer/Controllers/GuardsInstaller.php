<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Controllers;

use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\FluteRequest;

trait GuardsInstaller
{
    /** Anyone may open the wizard; every write needs the page's CSRF token. */
    protected function guardInstallerAccess(FluteRequest $request): mixed
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD') || $request->isMethod('OPTIONS')) {
            return null;
        }

        $token =
            $request->input('_csrf_token') ?? $request->input('x-csrf-token') ?? $request->headers->get(
                'X-CSRF-Token',
            ) ?? $request->headers->get('x-csrf-token');

        if (!is_string($token) || !app(CsrfTokenService::class)->validateToken($token)) {
            return response()->error(403, __('def.csrf_expired'));
        }

        return null;
    }
}
