<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Controllers;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\PlayerTimeline;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

/** The body of one module tab of the player card, asked for when the tab is opened or about to be. */
final class PlayerTabController extends BaseController
{
    public function show(FluteRequest $request): Response
    {
        $id = (int) $request->input('id');
        $player = $id > 0 ? Player::findByPK($id) : null;
        $tab = $player === null
            ? null
            : app(PlayerTimeline::class)->tabs($player, true, (string) $request->input('tab'))[0] ?? null;

        return $tab === null ? new Response('', 404) : new Response($tab['body']);
    }
}
