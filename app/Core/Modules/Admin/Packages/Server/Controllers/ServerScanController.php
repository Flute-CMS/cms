<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Controllers;

use Flute\Admin\Packages\Server\Integrations\ServerScanService;
use Flute\Admin\Packages\Server\Services\ServerLiveStatusService;
use Flute\Admin\Packages\Server\Support\GamePreview;
use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Services\SessionService;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lazy HTML fragment of one server's auto-scan results; credentials stay in the server-side scan cache.
 */
final class ServerScanController extends BaseController
{
    public function scan(FluteRequest $request): Response
    {
        $id = (int) $request->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return new Response('', 404);
        }

        $service = app(ServerScanService::class);
        $scan = $service->scan($server);

        $existing = [];
        foreach ($scan['suggestions'] as $suggestion) {
            $integration = (string) $suggestion['integration'];
            if ($service->existingConnection($server, $integration) !== null) {
                $existing[$integration] = true;
            }
        }

        // Panel-sourced preview, fetched lazily per card so the grid never fans probes out at once.
        $status = app(ServerLiveStatusService::class)->snapshot($server);

        $html = (string) view('admin-server::partials.scan-results', [
            'server' => $server,
            'scan' => $scan,
            'existing' => $existing,
            'linked' => $service->isLinked($server),
            'status' => $status,
        ]);

        return new Response($html);
    }

    /** The add wizard's hover card: the game's Steam trailer URL, if any (streamed from Steam's CDN). */
    public function gamePreview(FluteRequest $request): Response
    {
        $mod = (string) $request->input('mod', '');
        if (!array_key_exists($mod, ServerGames::options())) {
            return new JsonResponse(null, 404);
        }
        app(SessionService::class)->close(); // @mago-expect analysis:mixed-method-access — app() is untyped

        return new JsonResponse(['video' => GamePreview::trailer($mod)], 200, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
