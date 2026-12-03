<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Handlers;

use Flute\Admin\Packages\Discord\Support\DiscordChecks;
use Flute\Admin\Packages\Discord\Support\DiscordState;
use Flute\Admin\Packages\Discord\Support\DiscordSteps;
use Flute\Admin\Packages\Roles\Support\DiscordProbe;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Discord\DiscordApiException;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Resilience\ProxyUrl;

/**
 * Step 2: stores the bot token after checking it with Discord. An empty field keeps it; a new token drops the stored public key.
 */
final class SaveDiscordBotAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $token = trim((string) $ctx->input('token', ''));
        $settings = DiscordApi::settings();

        if ($token === '' && $settings['token'] === '') {
            return ActionResult::make()->validationErrors(['token' => __('admin-discord.errors.token')]);
        }

        $proxy = trim((string) $ctx->input('proxy', ''));
        if ($proxy !== '' && !ProxyUrl::valid($proxy)) {
            return ActionResult::make()->validationErrors(['proxy' => __('admin-discord.errors.proxy')]);
        }
        $proxy = ProxyUrl::keepPassword($proxy, DiscordSteps::storedProxy());

        session()->close();
        // Failures through the old address may have opened the breaker; the admin asks for a fresh try.
        OutboundHttp::global()->getBreaker()?->success('discord_bot');

        if ($token !== '') {
            // Asked with the pasted token before it is stored: a wrong paste must not replace a working one.
            try {
                $app = (array) ( new DiscordApi($token, null, ProxyUrl::guzzle($proxy)) )->call(
                    'GET',
                    '/applications/@me',
                );
            } catch (DiscordApiException $e) {
                return ActionResult::make()->validationErrors(['token' => DiscordChecks::message($e)]);
            }

            if ((string) ( $app['id'] ?? '' ) !== $settings['application_id']) {
                return ActionResult::make()->validationErrors(['token' => __('admin-discord.checks.app_mismatch')]);
            }
        }

        ( new DiscordProbe() )->saveKeys($token, $settings['guild_id'], $token !== '' ? '' : null, $proxy);

        DiscordChecks::run();

        foreach (['token_fail', 'app_missing', 'app_mismatch'] as $problem) {
            $row = DiscordChecks::find($problem);
            if ($row !== null) {
                return ActionResult::make()->validationErrors([
                    'token' => DiscordChecks::detail($row) ?: __('admin-discord.checks.' . $problem),
                ]);
            }
        }

        return ActionResult::make()->location(DiscordState::stepUrl('server'));
    }
}
