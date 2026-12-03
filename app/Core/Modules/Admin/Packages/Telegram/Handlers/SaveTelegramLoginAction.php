<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram\Handlers;

use Flute\Admin\Packages\Social\Support\ClearsSocialCache;
use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Admin\Packages\Telegram\Support\TelegramState;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Sign-in step: the client id is the bot id (token before the colon); the secret is kept on the provider row.
 */
final class SaveTelegramLoginAction
{
    use ClearsSocialCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $on = in_array($ctx->input('login'), ['1', 'on', 'true', true, 1], true);
        $social = TelegramState::login();

        if (!$on) {
            if ($social !== null && $social->enabled) {
                $this->save($social, false, null);
            }

            return ActionResult::make()->location(TelegramState::stepUrl('done'));
        }

        $secret = trim((string) $ctx->input('secret', ''));
        $stored = trim((string) ( $social?->getSettings()['keys']['secret'] ?? '' ));
        if ($secret === '' && $stored === '') {
            return ActionResult::make()->validationErrors(['secret' => __('admin-telegram.errors.secret')]);
        }

        if ($social === null) {
            $social = new SocialNetwork();
            $social->key = 'Telegram';
            $social->icon = ( new SocialDriverCatalog() )->iconFor('Telegram');
            $social->allowToRegister = true;
            $social->cooldownTime = 0;
            $social->settings = ['keys' => []];
        }

        $this->save($social, true, $secret !== '' ? $secret : $stored);

        return ActionResult::make()->location(TelegramState::stepUrl('done'));
    }

    private function save(SocialNetwork $social, bool $enabled, #[\SensitiveParameter] ?string $secret): void
    {
        $isNew = !isset($social->id);

        if ($secret !== null) {
            $botId = strstr((string) config('app.telegram_bot_token', ''), ':', true);
            $settings = $social->settings;
            $keys = is_array($settings['keys'] ?? null) ? $settings['keys'] : [];
            $settings['keys'] = array_merge($keys, [
                'id' => is_string($botId) ? $botId : '',
                'secret' => $secret,
            ]);
            $social->settings = $settings;
        }
        $social->enabled = $enabled;

        app(AdminAuthorization::class)->authorizeRecord(
            $social,
            $isNew ? 'socials.create' : 'socials.update',
            'admin.socials',
        );
        $social->saveOrFail();

        ( new ContentAuditRecorder() )->social($isNew ? 'admin.social.created' : 'admin.social.updated', $social);
        $this->clearSocialCache();
    }
}
