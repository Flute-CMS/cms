<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Handlers;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Platform\Exceptions\PlatformRateLimitException;
use Flute\Core\Platform\Services\PlatformSyncService;
use GuzzleHttp\Exception\GuzzleException;
use Throwable;

/**
 * Binds this installation to the platform, then keeps the key. A key the platform refused never reaches config.
 * An empty field re-sends the key already in config: the installer can save one without binding it.
 */
final class ConnectFluteKeyAction
{
    public const EVENT = 'flute:platform-key';

    public function __invoke(PageContext $ctx): ActionResult
    {
        $key = trim((string) $ctx->input('flute_key', ''));
        $key = $key !== '' ? $key : (string) config('app.flute_key', '');

        if ($key === '') {
            return ActionResult::make()->validationErrors([
                'flute_key' => __('admin-main-settings.flute_key.required'),
            ]);
        }

        $domain = self::domain();

        try {
            $entitlements = app(PlatformSyncService::class)->activate($key, $domain);
        } catch (Throwable $e) {
            return ActionResult::make()->validationErrors(self::failure($e, $domain));
        }

        config()->set('app.flute_key', $key);
        config()->saveOne('app');

        ( new AdminAuditRecorder() )->record('admin.platform.connected', 'platform', null, ['domain' => $domain]);

        return ActionResult::make()
            ->replace(
                '#flute-key-body',
                view('admin-main-settings::flute-key.done', [
                    'domain' => $domain,
                    'entitlements' => is_array($entitlements) ? $entitlements : [],
                ])->render(),
            )
            ->event(self::EVENT, ['connected' => true])
            ->withDedicatedAudit();
    }

    public static function domain(): string
    {
        return (string) parse_url((string) config('app.url'), PHP_URL_HOST);
    }

    /**
     * Platform answer → where the message goes: a key the platform refused (a
     * `license.*` envelope) belongs under the field; anything else (offline, 5xx,
     * an endpoint answering without an envelope) means the key was never judged, so it goes above the form.
     *
     * @return array<string, string>
     */
    public static function failure(Throwable $e, string $domain): array
    {
        if ($e instanceof PlatformRateLimitException) {
            return ['_form' => __('admin-main-settings.flute_key.rate_limited')];
        }

        if ($e instanceof PlatformException && str_starts_with($e->envelopeCode(), 'license.')) {
            return ['flute_key' => match ($e->envelopeCode()) {
                'license.not_found' => __('admin-main-settings.license.not_found'),
                'license.inactive' => __('admin-main-settings.license.inactive'),
                'license.max_activations' => __('admin-main-settings.license.max_activations'),
                'license.bad_domain' => __('admin-main-settings.license.bad_domain', ['domain' => $domain]),
                'license.domain_unverified' => __('admin-main-settings.license.domain_unverified', [
                    'domain' => $domain,
                ]),
                'license.domain_in_use' => __('admin-main-settings.license.domain_in_use', ['domain' => $domain]),
                default => __('admin-main-settings.license.error'),
            }];
        }

        // The platform answered, just not with an envelope (404 page, 5xx):
        // the network is fine, the service is not — say so, not "check HTTPS".
        if ($e instanceof PlatformException && $e->httpStatus() > 0) {
            logs('platform')->warning('Flute key binding: platform answered ' . $e->httpStatus(), ['exception' => $e]);

            return ['_form' => __('admin-main-settings.flute_key.service_down', ['status' => $e->httpStatus()])];
        }

        if ($e instanceof PlatformException || $e instanceof GuzzleException) {
            return ['_form' => __('admin-main-settings.flute_key.unreachable')];
        }

        logs('platform')->warning('Flute key binding failed: ' . $e->getMessage(), ['exception' => $e]);

        return ['_form' => __('admin-main-settings.license.error')];
    }
}
