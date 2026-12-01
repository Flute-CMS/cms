<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Bots\Support;

use Flute\Admin\Packages\Bots\Pages\BotCommandsPage;
use Flute\Admin\Packages\Discord\Support\DiscordChecks;
use Flute\Admin\Packages\Telegram\Support\TelegramChecks;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Discord\DiscordApiException;
use Flute\Core\Bots\Discord\DiscordCommandSync;
use Flute\Core\Modules\Notifications\Telegram\TelegramApiException;
use Flute\Core\Modules\Notifications\Telegram\TelegramSetup;

final class BotMenuSync
{
    private const FAILED = 'bots.menu.failed';

    public static function run(PageContext $ctx): ActionResult
    {
        session()->close();

        $done = [];
        $failed = [];
        $skipped = [];

        if ((string) config('app.telegram_bot_token', '') === '') {
            $skipped[] = __('admin-bots.sync.telegram_off');
        } else {
            try {
                $count = app(TelegramSetup::class)->syncCommands(__('profile.telegram.bot.command'));
                $done[] = __('admin-bots.sync.telegram_done', [':count' => $count]);
            } catch (TelegramApiException $e) {
                $failed[] = __('admin-bots.sync.telegram_failed', [':message' => TelegramChecks::message($e)]);
            }
        }

        $discord = DiscordApi::settings();
        if ($discord['token'] === '' || $discord['application_id'] === '') {
            $skipped[] = __('admin-bots.sync.discord_off');
        } else {
            try {
                $count = app(DiscordCommandSync::class)->sync(
                    DiscordApi::configured(),
                    $discord['application_id'],
                    $discord['guild_id'],
                );
                $done[] = __('admin-bots.sync.discord_done', [':count' => $count]);
            } catch (DiscordApiException $e) {
                $failed[] = __('admin-bots.sync.discord_failed', [':message' => DiscordChecks::message($e)]);
            }
        }

        $result = ActionResult::make()->reload(BotCommandsPage::MENU);
        if ($failed !== []) {
            cache()->set(self::FAILED, $failed);

            return $result->toast(implode(' · ', [...$failed, ...$done, ...$skipped]), 'error');
        }

        cache()->delete(self::FAILED);
        if ($done === []) {
            return $result->toast(__('admin-bots.sync.nothing'), 'warning');
        }
        BotCommandSettings::synced();

        return $result->toast(implode(' · ', [...$done, ...$skipped]), $skipped === [] ? 'success' : 'warning');
    }

    /** @return list<string> what went wrong at the last update, until one goes through */
    public static function failures(): array
    {
        $failed = cache()->get(self::FAILED, []);

        return is_array($failed) ? array_values(array_filter($failed, is_string(...))) : [];
    }
}
