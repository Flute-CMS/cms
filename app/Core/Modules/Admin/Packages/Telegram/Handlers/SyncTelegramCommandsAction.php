<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram\Handlers;

use Flute\Admin\Packages\Telegram\Support\TelegramChecks;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Notifications\Telegram\TelegramApiException;
use Flute\Core\Modules\Notifications\Telegram\TelegramSetup;

final class SyncTelegramCommandsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        session()->close();

        try {
            $count = app(TelegramSetup::class)->syncCommands(__('profile.telegram.bot.command'));
        } catch (TelegramApiException $e) {
            return ActionResult::make()->toast(TelegramChecks::message($e), 'error');
        }

        return ActionResult::make()->toast(__('admin-telegram.commands.done', [':count' => $count]), 'success');
    }
}
