<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Handlers;

use Flute\Admin\Packages\Social\Support\ClearsSocialCache;
use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Admin\Packages\Social\Support\SteamAuthProvisioner;
use Flute\Admin\Packages\Social\Surfaces\SocialSetupSurface;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\SocialNetwork;
use Throwable;

/**
 * Save the Connect modal: Steam writes the site key (app.steam_api); OAuth stores client id and secret on the row.
 * The Steam key write touches site config, so it also needs admin.system.
 */
final class ConnectProviderAction
{
    use ClearsSocialCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $catalog = new SocialDriverCatalog();
        $driver = trim((string) $ctx->input('driver', ''));

        if (!array_key_exists($driver, $catalog->allDrivers())) {
            return ActionResult::make()->toast(__('admin-social.fields.driver.placeholder'), 'error');
        }

        return $driver === 'Steam' ? $this->connectSteam($ctx) : $this->connectOAuth($ctx, $driver, $catalog);
    }

    private function connectSteam(PageContext $ctx): ActionResult
    {
        if (!$ctx->can('admin.system')) {
            return ActionResult::make()->toast(__('admin-social.setup.steam_needs_system'), 'error');
        }

        $key = trim((string) $ctx->input('steam_api', '')) ?: trim((string) config('app.steam_api', ''));
        if (preg_match('/^[A-F0-9]{32}$/i', $key) !== 1) {
            return ActionResult::make()->validationErrors(['steam_api' => __('admin-social.setup.steam_key_invalid')]);
        }

        config()->set('app.steam_api', $key);
        config()->saveOne('app');

        ( new SteamAuthProvisioner() )->ensureFor($key);
        $this->enableExisting(['Steam', 'HttpsSteam']);

        return $this->done('Steam');
    }

    private function connectOAuth(PageContext $ctx, string $driver, SocialDriverCatalog $catalog): ActionResult
    {
        $id = trim((string) $ctx->input('client_id', ''));
        $secret = trim((string) $ctx->input('client_secret', ''));
        if ($secret === '') {
            $stored = SocialNetwork::findOne(['key' => $driver])?->getSettings()['secret'] ?? '';
            $secret = is_scalar($stored) ? trim((string) $stored) : '';
        }

        $errors = array_filter([
            'client_id' => $id === '' ? __('admin-social.setup.required') : null,
            'client_secret' => $secret === '' ? __('admin-social.setup.required') : null,
        ]);
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $error = $this->storeOAuth($driver, $id, $secret);
        if ($error !== null) {
            return ActionResult::make()->toast($error, 'error');
        }

        return $this->done($catalog->labelFor($driver));
    }

    /**
     * Stores an OAuth provider's client id + secret on its row (created with sane
     * defaults) and switches it on. Returns the error text, or null when saved.
     */
    public function storeOAuth(string $driver, string $id, #[\SensitiveParameter] string $secret): ?string
    {
        $catalog = new SocialDriverCatalog();
        $social = SocialNetwork::findOne(['key' => $driver]);
        $isNew = $social === null;

        if ($isNew) {
            $social = new SocialNetwork();
            $social->key = $driver;
            $social->icon = $catalog->iconFor($driver);
            $social->allowToRegister = true;
            $social->cooldownTime = 0;
            $social->settings = ['keys' => []];
        }

        $settings = $social->settings;
        $settings['keys'] = array_merge((array) ( $settings['keys'] ?? [] ), ['id' => $id, 'secret' => $secret]);
        $social->settings = $settings;
        $social->enabled = true;

        app(AdminAuthorization::class)->authorizeRecord(
            $social,
            $isNew ? 'socials.create' : 'socials.update',
            'admin.socials',
        );

        try {
            $social->saveOrFail();
        } catch (Throwable $e) {
            return (string) __('admin-social.messages.save_error', ['message' => $e->getMessage()]);
        }

        ( new ContentAuditRecorder() )->social($isNew ? 'admin.social.created' : 'admin.social.updated', $social);
        $this->clearSocialCache();

        return null;
    }

    /** @param list<string> $keys */
    private function enableExisting(array $keys): void
    {
        foreach ($keys as $key) {
            $social = SocialNetwork::findOne(['key' => $key]);
            if ($social !== null && !$social->enabled) {
                $social->enabled = true;
                $social->save();
            }
        }
    }

    private function done(string $label): ActionResult
    {
        $this->clearSocialCache();

        return ActionResult::make()
            ->toast(__('admin-social.setup.connected', [':name' => $label]), 'success')
            ->closeSurface(SocialSetupSurface::ID)
            ->reload('socials-providers')
            ->withDedicatedAudit();
    }
}
