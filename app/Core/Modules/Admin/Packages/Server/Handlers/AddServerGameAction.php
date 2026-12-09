<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Pages\ServerAddPage;
use Flute\Admin\Packages\Server\Support\ServerAddDraft;
use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class AddServerGameAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $mod = (string) $ctx->input('mod', '');

        if (!array_key_exists($mod, ServerGames::options())) {
            // Tiles are not a kit field, so the message goes to the form slot.
            return ActionResult::make()->validationErrors(['_form' => __('admin-server.add.errors.pick_game')]);
        }

        $wizard = ServerAddDraft::token($ctx) ?: ServerAddDraft::start();
        $draft = ServerAddDraft::get($wizard);

        // Switching game drops an address typed for the previous one's port.
        if (( $draft['mod'] ?? null ) !== $mod) {
            ServerAddDraft::merge($wizard, ['mod' => $mod, 'ip' => '', 'port' => '']);
        }

        return ActionResult::make()->location(ServerAddPage::url('address', $wizard));
    }
}
