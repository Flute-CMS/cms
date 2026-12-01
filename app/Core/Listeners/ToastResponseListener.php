<?php

declare(strict_types = 1);

namespace Flute\Core\Listeners;

use Flute\Core\Events\ResponseEvent;
use Flute\Core\Services\ToastService;

class ToastResponseListener
{
    public static function onRouteResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        $request = request();

        // Reading drains the session queue, so only drain where the header reaches
        // the client: an async, non-redirect response. A full page renders them via
        // the toasts partial; a redirect (followed transparently by the browser, XHR
        // included) leaves them for the page it lands on.
        if (!$request->isXmlHttpRequest() && !$request->headers->has('HX-Request')) {
            return;
        }

        if ($response->isRedirection()) {
            return;
        }

        /** @var ToastService $toastService */
        $toastService = app(ToastService::class);
        $toasts = $toastService->getToasts();

        if (!empty($toasts)) {
            $response->headers->set('X-Toasts', (string) json_encode($toasts));
        }
    }
}
