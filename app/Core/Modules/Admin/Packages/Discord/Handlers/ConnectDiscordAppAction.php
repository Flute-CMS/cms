<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Handlers;

use Flute\Admin\Packages\Discord\Support\DiscordState;
use Flute\Admin\Packages\Social\Handlers\ConnectProviderAction;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Step 1: the application's client id and secret. Saving them enables Discord sign-in; an empty secret keeps the stored one.
 */
final class ConnectDiscordAppAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = trim((string) $ctx->input('client_id', ''));
        $secret = trim((string) $ctx->input('client_secret', ''));

        if ($secret === '') {
            $stored = SocialNetwork::findOne(['key' => DiscordApi::PROVIDER])?->getSettings()['secret'] ?? '';
            $secret = is_scalar($stored) ? trim((string) $stored) : '';
        }

        $errors = array_filter([
            'client_id' => !ctype_digit($id) ? __('admin-discord.errors.client_id') : null,
            'client_secret' => $secret === '' ? __('admin-social.setup.required') : null,
        ]);
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $error = ( new ConnectProviderAction() )->storeOAuth(DiscordApi::PROVIDER, $id, $secret);
        if ($error !== null) {
            return ActionResult::make()->validationErrors(['_form' => $error]);
        }

        return ActionResult::make()->location(DiscordState::stepUrl('bot'))->withDedicatedAudit();
    }
}
