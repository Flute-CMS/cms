<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Controllers;

use Flute\Core\Modules\Notifications\Services\TelegramNotifier;
use Flute\Core\Modules\Notifications\Telegram\TelegramLinks;
use Flute\Core\Modules\Notifications\Telegram\TelegramUpdates;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Bot API webhook (checked by the secret-token header, not CSRF) and the Connect and Disconnect Telegram buttons.
 */
class TelegramController extends BaseController
{
    #[Post('/telegram/webhook', name: 'telegram.webhook', withoutMiddleware: ['csrf', 'maintenance'])]
    public function webhook(FluteRequest $request): Response
    {
        $secret = (string) config('app.telegram_webhook_secret', '');
        if (!TelegramUpdates::verifySecret($request->headers->get('X-Telegram-Bot-Api-Secret-Token'), $secret)) {
            return response()->make('', 403);
        }

        $update = json_decode($request->getContent(), true);

        try {
            if (is_array($update)) {
                app(TelegramUpdates::class)->handle($update);
            }
        } catch (Throwable $e) {
            // Telegram redelivers on any non-2xx: a broken update must not loop forever.
            logs()->warning('Telegram webhook update failed: ' . $e->getMessage());
        }

        return response()->make('', 200);
    }

    #[Post('/telegram/link', name: 'telegram.link', middleware: ['auth', 'csrf'])]
    public function link(): Response
    {
        $bot = TelegramNotifier::botUsername();
        if (!TelegramNotifier::isConfigured() || $bot === '') {
            return redirect()->back()->withErrors(__('profile.telegram.not_configured'));
        }

        $code = app(TelegramLinks::class)->issue((int) user()->id);

        return redirect(TelegramLinks::deepLink($bot, $code));
    }

    #[Post('/telegram/unlink', name: 'telegram.unlink', middleware: ['auth', 'csrf'])]
    public function unlink(): Response
    {
        TelegramLinks::unlink((int) user()->id);

        return redirect()->back()->with('success', __('profile.telegram.unlinked'));
    }
}
