<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Http;

use Flute\Core\Platform\Connect\PlatformConnect;
use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ConnectController extends BaseController
{
    private const BACK = '/admin/main-settings#site';

    #[Route(
        uri: '/admin/platform/connect',
        methods: ['GET'],
        name: 'admin.platform.connect',
        middleware: ['can:admin.boss', 'elevated'],
    )]
    public function start(PlatformConnect $connect): RedirectResponse
    {
        $url = $connect->start((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return new RedirectResponse($url);
    }

    #[Route(
        uri: PlatformConnect::PROOF_PATH . '{challenge}',
        methods: ['GET'],
        name: 'platform.connect.proof',
        middleware: ['throttle:ip,30,60'],
    )]
    public function proof(string $challenge): Response
    {
        if (!PlatformConnect::pendingProof($challenge)) {
            return new Response('', 404);
        }

        return new Response('flute-verify=' . $challenge, 200, [
            'Content-Type' => 'text/plain',
            'Cache-Control' => 'no-store',
        ]);
    }

    #[Route(
        uri: '/admin/platform/connect/callback',
        methods: ['GET'],
        name: 'admin.platform.connect.callback',
        middleware: ['can:admin.boss', 'throttle:user,10,60'],
    )]
    public function callback(FluteRequest $request, PlatformConnect $connect): RedirectResponse
    {
        $state = (string) $request->query->get('state', '');

        if ($request->query->has('error')) {
            $connect->consume($state);
            $this->toast(__('admin-main-settings.platform.connect_cancelled'), 'warning');

            return new RedirectResponse(url(self::BACK)->get());
        }

        try {
            $connect->finish((string) $request->query->get('code', ''), $state);
            $this->toast(__('admin-main-settings.platform.connect_done'), 'success');
        } catch (PlatformException $e) {
            logs('platform')->warning('Platform connect failed: ' . $e->envelopeCode() . ' ' . $e->getMessage());
            $this->toast(__(
                'admin-main-settings.platform.'
                . ( $e->envelopeCode() === 'connect.state' ? 'connect_expired' : 'connect_failed' ),
            ));
        } catch (Throwable $e) {
            logs('platform')->warning('Platform connect failed: ' . $e->getMessage());
            $this->toast(__('admin-main-settings.platform.connect_unreachable'));
        }

        return new RedirectResponse(url(self::BACK)->get());
    }
}
