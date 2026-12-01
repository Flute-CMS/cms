<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Notifications\Services\TelegramNotifier;

final class SendTelegramTestAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $user = user()->getCurrentUser();
        $chat = $user !== null ? TelegramNotifier::chatIdFor($user) : null;

        $text = __('admin-telegram.test.text', [':site' => (string) config('app.name', '')]);
        $sent = $chat !== null && app(TelegramNotifier::class)->send($chat, TelegramNotifier::formatMessage('', $text));

        return $sent
            ? ActionResult::make()->toast(__('admin-telegram.test.sent'), 'success')
            : ActionResult::make()->toast(__('admin-telegram.test.failed'), 'error');
    }
}
