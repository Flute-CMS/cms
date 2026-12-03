<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Handlers;

use Flute\Admin\Packages\Social\Support\ClearsSocialCache;
use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\SocialNetwork;
use Throwable;

/**
 * Updates a social network; driver key is immutable, settings re-extracted via SocialDriverCatalog to the legacy JSON shape.
 * OAuth secrets are stored plaintext in settings by design.
 */
final class UpdateSocialAction
{
    use ClearsSocialCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $social = $id > 0 ? SocialNetwork::findByPK($id) : null;

        if ($social === null) {
            return ActionResult::make()->toast(__('admin-social.messages.not_found'), 'error');
        }

        $icon = trim((string) $ctx->input('icon', ''));
        if ($icon === '') {
            return ActionResult::make()->validationErrors(['icon' => __('admin-social.fields.icon.label')]);
        }

        $steamKey = trim((string) $ctx->input('steam_api', ''));
        $savesSteamKey =
            in_array($social->key, ['Steam', 'HttpsSteam'], true)
            && $steamKey !== ''
            && $steamKey !== (string) config('app.steam_api', '');
        if ($savesSteamKey && !$ctx->can('admin.system')) {
            return ActionResult::make()->toast(__('admin-social.setup.steam_needs_system'), 'error');
        }
        if ($savesSteamKey && preg_match('/^[A-F0-9]{32}$/i', $steamKey) !== 1) {
            return ActionResult::make()->validationErrors(['steam_api' => __('admin-social.setup.steam_key_invalid')]);
        }

        $catalog = new SocialDriverCatalog();
        $settings = $catalog->extractSettingsFromRequest($catalog->keepStoredSecrets(
            $ctx->all(),
            $social->getSettings(),
        ));

        $social->icon = $icon;
        $social->allowToRegister = filter_var($ctx->input('allow_to_register', false), FILTER_VALIDATE_BOOLEAN);
        $social->cooldownTime = max(0, (int) $ctx->input('cooldown_time', 0));
        // Provider keys the form does not draw (fields, display, version) stay as stored; what was posted wins.
        $stored = $social->settings;
        if ($catalog->switchesToOAuth2($social->key, $stored, (string) ( $settings['keys']['id'] ?? '' ))) {
            $settings['version'] = '2';
        }
        $settings['keys'] = array_replace(is_array($stored['keys'] ?? null) ? $stored['keys'] : [], $settings['keys']);
        $social->settings = array_replace($stored, $settings);

        try {
            $social->saveOrFail();
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->toast(__('admin-social.messages.save_error', [
                'message' => __('def.internal_server_error'),
            ]), 'error');
        }

        if ($savesSteamKey) {
            config()->set('app.steam_api', $steamKey);
            config()->saveOne('app');
        }

        $this->clearSocialCache();

        ( new ContentAuditRecorder() )->social('admin.social.updated', $social);

        return ActionResult::make()
            ->toast(__('admin-social.messages.save_success'), 'success')
            ->closeSurface('social-surface')
            ->reload('socials-providers')
            ->withDedicatedAudit();
    }
}
