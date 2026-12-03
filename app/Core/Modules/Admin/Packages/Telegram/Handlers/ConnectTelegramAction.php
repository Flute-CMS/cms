<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram\Handlers;

use Flute\Admin\Packages\Telegram\Support\TelegramChecks;
use Flute\Admin\Packages\Telegram\Support\TelegramState;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Notifications\Telegram\TelegramApiException;
use Flute\Core\Modules\Notifications\Telegram\TelegramSetup;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Resilience\ProxyUrl;

/**
 * Step Bot: getMe validates the token before anything is stored; an unknown token is a field error, unreachable Telegram a form error.
 * An empty token reconnects the stored one; the proxy and Bot API address are tried before they are saved.
 */
final class ConnectTelegramAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $token = trim((string) $ctx->input('token', ''));
        if ($token === '' && TelegramState::connected()) {
            $token = trim((string) config('app.telegram_bot_token', ''));
        }
        if ($token === '') {
            return ActionResult::make()->validationErrors(['token' => __('admin-telegram.errors.token_empty')]);
        }

        $proxy = trim((string) $ctx->input('proxy', ''));
        if ($proxy !== '' && !ProxyUrl::valid($proxy)) {
            return ActionResult::make()->validationErrors(['proxy' => __('admin-telegram.errors.proxy')]);
        }

        $apiUrl = rtrim(trim((string) $ctx->input('api_url', '')), '/');
        if ($apiUrl !== '' && !self::httpUrl($apiUrl)) {
            return ActionResult::make()->validationErrors(['api_url' => __('admin-telegram.errors.api_url')]);
        }

        $stored = [
            'app.telegram_proxy' => (string) config('app.telegram_proxy', ''),
            'app.telegram_api_url' => (string) config('app.telegram_api_url', ''),
        ];
        config()->set('app.telegram_proxy', ProxyUrl::keepPassword($proxy, $stored['app.telegram_proxy']));
        config()->set('app.telegram_api_url', $apiUrl);

        session()->close();
        // Failures through the old address may have opened the breaker; the admin asks for a fresh try.
        OutboundHttp::global()->getBreaker()?->success('telegram');

        try {
            app(TelegramSetup::class)->connect($token);
        } catch (TelegramApiException $e) {
            // Unsaved: a worker would otherwise keep sending every Telegram call through the address that failed.
            foreach ($stored as $key => $value) {
                config()->set($key, $value);
            }

            return ActionResult::make()->validationErrors([
                $e->reason === TelegramApiException::NETWORK ? '_form' : 'token' => TelegramChecks::message($e),
            ]);
        }

        TelegramChecks::run();

        return ActionResult::make()->location(TelegramState::stepUrl('setup'));
    }

    private static function httpUrl(string $url): bool
    {
        return (
            filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
        );
    }
}
