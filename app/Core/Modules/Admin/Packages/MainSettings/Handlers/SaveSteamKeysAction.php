<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Core\Services\AuditLogService;

/**
 * Reserve Steam keys: one per line, taken in turn when Steam refuses or limits the main key.
 */
final class SaveSteamKeysAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $main = (string) config('app.steam_api', '');
        $posted = trim((string) $ctx->input('steam_api_keys', ''));
        $clear = filter_var(
            $ctx->input('steam_api_keys' . SettingsPersister::CLEAR_SUFFIX, false),
            FILTER_VALIDATE_BOOLEAN,
        );

        // The saved keys are never drawn back into the form: an empty field keeps them, the clear box removes them.
        $source = $posted === '' && !$clear
            ? array_map(strval(...), (array) config('app.steam_api_keys', []))
            : ( ( $clear ? [] : preg_split('/[\s,;]+/', $posted) ) ?: [] );

        $keys = array_values(array_unique(array_filter(
            array_map(trim(...), $source),
            static fn(string $key): bool => $key !== '' && $key !== $main,
        )));

        foreach ($keys as $i => $key) {
            if (preg_match('/^[A-F0-9]{32}$/i', $key) !== 1) {
                return ActionResult::make()->validationErrors([
                    'steam_api_keys' => __('admin-main-settings.steam_key.reserve_invalid', [
                        'n' => $i + 1,
                    ]),
                ]);
            }
        }

        config()->set('app.steam_api_keys', $keys);
        config()->saveOne('app');
        app(AuditLogService::class)->record('settings.steam_keys', 'settings', 'app.steam_api_keys', [
            'count' => count($keys),
        ]);

        return ActionResult::make()
            ->toast(__('admin-main-settings.steam_key.reserve_saved'), 'success')
            ->replace('#settings-steam-key', view('admin-main-settings::steam-key')->render())
            ->withDedicatedAudit();
    }
}
