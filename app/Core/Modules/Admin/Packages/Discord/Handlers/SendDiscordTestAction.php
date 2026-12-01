<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Handlers;

use Flute\Admin\Packages\Discord\Support\DiscordChecks;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Auth\SocialAccounts;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Discord\DiscordApiException;
use Flute\Core\Bots\Discord\DiscordChannel;

/** A direct message to the signed-in admin's own linked Discord account. */
final class SendDiscordTestAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $user = user()->getCurrentUser();
        $recipient = $user !== null ? app(SocialAccounts::class)->externalId($user, DiscordApi::PROVIDER) : null;
        if ($recipient === null) {
            return ActionResult::make()->toast(__('admin-discord.test.not_linked'), 'error');
        }

        $site = (string) config('app.name', '');
        session()->close();

        try {
            DiscordChannel::deliver(
                DiscordApi::configured(),
                $recipient,
                $site,
                __('admin-discord.test.text', [':site' => $site]),
                (string) url('/'),
            );
        } catch (DiscordApiException $e) {
            // 403 = Discord will not deliver: no shared server, or the user closed direct messages.
            return ActionResult::make()->toast(
                $e->status === 403 ? __('admin-discord.test.closed') : DiscordChecks::message($e),
                'error',
            );
        }

        return ActionResult::make()->toast(__('admin-discord.test.sent'), 'success');
    }
}
