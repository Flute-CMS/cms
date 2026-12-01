<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram\Handlers;

use Flute\Admin\Packages\Social\Support\ClearsSocialCache;
use Flute\Admin\Packages\Telegram\Support\TelegramChecks;
use Flute\Admin\Packages\Telegram\Support\TelegramState;
use Flute\Admin\Packages\Telegram\Surfaces\TelegramDisconnectSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Notifications\Telegram\TelegramSetup;

/** Forgets the token, drops the webhook and switches Telegram sign-in off; people's chat links stay. */
final class DisconnectTelegramAction
{
    use ClearsSocialCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        session()->close();
        app(TelegramSetup::class)->disconnect();
        TelegramChecks::forget();

        $social = TelegramState::login();
        if ($social !== null && $social->enabled) {
            $social->enabled = false;
            $social->saveOrFail();
            $this->clearSocialCache();
        }

        return ActionResult::make()
            ->toast(__('admin-telegram.disconnect.done'), 'success')
            ->closeSurface(TelegramDisconnectSurface::ID)
            ->location((string) url('/admin/main-settings#notifications'));
    }
}
