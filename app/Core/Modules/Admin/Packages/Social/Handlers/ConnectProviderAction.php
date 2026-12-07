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
use Hybridauth\Provider\Apple;
use Hybridauth\Provider\GitLab;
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

        $borrowsGoogle = $id === '' && $catalog->borrowsGoogleKeys($driver);
        if ($borrowsGoogle) {
            $secret = '';
        }

        $errors = array_filter([
            'client_id' => $id === '' && !$borrowsGoogle ? __('admin-social.setup.required') : null,
            'client_secret' => $secret === '' && !$borrowsGoogle && $catalog->needsSecret($driver)
                ? __('admin-social.setup.required')
                : null,
        ]);
        $extraKeys = [];
        if ($driver === 'Apple') {
            $extraKeys = [
                'team_id' => strtoupper(trim((string) $ctx->input('team_id', ''))),
                'key_id' => strtoupper(trim((string) $ctx->input('key_id', ''))),
            ];
            $errors += $this->appleErrors($extraKeys, $secret);
        }
        if ($driver === 'GitLab') {
            $baseUrl = trim((string) $ctx->input('base_url', ''));
            $normalized = $baseUrl === '' ? '' : GitLab::normalizeBaseUrl($baseUrl);
            if ($normalized === null) {
                $errors['base_url'] = __('admin-social.setup.gitlab_url_invalid');
            } else {
                $extraKeys = ['base_url' => $normalized];
            }
        }
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $error = $this->storeOAuth($driver, $id, $secret, $extraKeys);
        if ($error !== null) {
            return ActionResult::make()->toast($error, 'error');
        }

        return $this->done($catalog->labelFor($driver));
    }

    /**
     * Stores an OAuth provider's client id + secret on its row (created with sane
     * defaults) and switches it on. Returns the error text, or null when saved.
     *
     * @param array<string, string> $extraKeys provider keys beside the id and secret (Apple: team_id, key_id)
     */
    public function storeOAuth(
        string $driver,
        string $id,
        #[\SensitiveParameter]
        string $secret,
        array $extraKeys = [],
    ): ?string {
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
        if ($catalog->switchesToOAuth2($driver, $isNew ? [] : $settings, $id)) {
            $settings['version'] = '2';
        }
        $settings['keys'] = array_merge((array) ( $settings['keys'] ?? [] ), [
            ...$extraKeys,
            'id' => $id,
            'secret' => $secret,
        ]);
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

    /**
     * Team ID and Key ID are both ten letters and digits; the key must be one OpenSSL can sign with.
     *
     * @param array{team_id: string, key_id: string} $keys
     * @return array<string, string>
     */
    private function appleErrors(array $keys, #[\SensitiveParameter] string $privateKey): array
    {
        $errors = [];
        foreach ($keys as $field => $value) {
            if (preg_match('/^[A-Z0-9]{10}$/', $value) !== 1) {
                $errors[$field] = __('admin-social.setup.apple.id_invalid');
            }
        }
        if ($privateKey !== '' && openssl_pkey_get_private(Apple::pem($privateKey)) === false) {
            $errors['client_secret'] = __('admin-social.setup.apple.key_invalid');
        }

        return $errors;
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
