<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Controllers;

use Flute\Admin\Packages\Server\Services\ServerLiveStatusService;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * The cards grid must not call this: fanning out panel probes exhausts PHP workers.
 */
final class ServerStatusController extends BaseController
{
    public function status(FluteRequest $request): Response
    {
        $id = (int) $request->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return $this->json(['success' => false], 404);
        }

        return $this->json(app(ServerLiveStatusService::class)->snapshot($server));
    }
}
