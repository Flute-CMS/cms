<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Handlers;

use Flute\Admin\Packages\Social\Support\ClearsSocialCache;
use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\SocialNetwork;
use Throwable;

/**
 * Create a social network from the surface form; authorized by the shared AdminAuthorization gate.
 * OAuth secrets are stored plaintext in settings by design.
 */
final class SaveSocialAction
{
    use ClearsSocialCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $catalog = new SocialDriverCatalog();

        $driverKey = trim((string) $ctx->input('driverKey', ''));
        if ($driverKey === '' || !array_key_exists($driverKey, $catalog->allDrivers())) {
            return ActionResult::make()->validationErrors([
                'driverKey' => __('admin-social.fields.driver.placeholder'),
            ]);
        }

        if (SocialNetwork::query()->where('key', $driverKey)->count() > 0) {
            return ActionResult::make()->toast(__('admin-social.messages.save_error', [
                'message' => $driverKey,
            ]), 'error');
        }

        $icon = trim((string) $ctx->input('icon', ''));
        if ($icon === '') {
            return ActionResult::make()->validationErrors(['icon' => __('admin-social.fields.icon.label')]);
        }

        $settings = $catalog->extractSettingsFromRequest($ctx->all());

        $social = new SocialNetwork();
        $social->key = $driverKey;
        $social->icon = $icon;
        $social->allowToRegister = filter_var($ctx->input('allow_to_register', false), FILTER_VALIDATE_BOOLEAN);
        $social->cooldownTime = max(0, (int) $ctx->input('cooldown_time', 0));
        if ($catalog->switchesToOAuth2($driverKey, [], (string) ( $settings['keys']['id'] ?? '' ))) {
            $settings['version'] = '2';
        }
        $social->settings = $settings;
        $social->enabled = true;

        app(AdminAuthorization::class)->authorizeRecord($social, 'socials.create', 'admin.socials');

        try {
            $social->saveOrFail();
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->toast(__('admin-social.messages.save_error', [
                'message' => __('def.internal_server_error'),
            ]), 'error');
        }

        $this->clearSocialCache();

        ( new ContentAuditRecorder() )->social('admin.social.created', $social);

        return ActionResult::make()
            ->toast(__('admin-social.messages.save_success'), 'success')
            ->closeSurface('social-surface')
            ->reload('socials-providers')
            ->withDedicatedAudit();
    }
}
