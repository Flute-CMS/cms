<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Controllers;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ServerCard;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

final class ServerTabController extends BaseController
{
    public function show(FluteRequest $request): Response
    {
        $id = (int) $request->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;
        $tab = $server === null
            ? null
            : app(ServerCard::class)->tabs(
                $server,
                static fn(string $permission): bool => user()->can($permission),
                true,
                (string) $request->input('tab'),
            )[0] ?? null;

        return $tab === null ? new Response('', 404) : new Response($tab['body']);
    }
}
