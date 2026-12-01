<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Middlewares;

use Closure;
use Flute\Core\Modules\Auth\Wire\LoginFlow;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

class ModalAuthMiddleware extends BaseMiddleware
{
    /**
     * @param FluteRequest $request The request instance
     * @param Closure $next The next middleware
     * @param mixed ...$args Additional arguments
     */
    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        $useModalAuth = config('auth.only_modal');

        if ($useModalAuth && !$request->htmx()->isHtmxRequest() && !$this->loginStepParked()) {
            return $this->error()->notFound();
        }

        return $next($request);
    }

    /**
     * A social or one-time-link sign-in that still owes the second factor or the
     * consent is sent to /login by a full redirect: the page must exist for it.
     */
    private function loginStepParked(): bool
    {
        if (!function_exists('app')) {
            return false;
        }

        $flow = app(LoginFlow::class);

        return $flow->isConsentPending() || $flow->isTwoFactorPending();
    }
}
