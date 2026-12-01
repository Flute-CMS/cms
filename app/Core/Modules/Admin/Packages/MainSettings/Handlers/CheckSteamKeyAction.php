<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Integrations\Steam\SteamKeys;
use Flute\Core\Services\SteamService;

/**
 * Checks every saved Steam key and writes the outcome into the row, so it stays readable after the click.
 */
final class CheckSteamKeyAction
{
    private const OUTCOMES = [
        'not_configured' => 'no_key',
        'http_4xx' => 'rejected',
        'key_rejected' => 'rejected',
        'rate_limited' => 'budget',
        'ip_limited' => 'budget',
        'limiter_unavailable' => 'budget',
    ];

    public function __construct(
        private readonly SteamService $steam,
        private readonly SteamKeys $keys,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $reasons = array_map($this->steam->checkKey(...), $this->keys->all());
        $reason = $reasons[0] ?? $this->steam->checkKey();
        $refused = count(array_filter($reasons, static fn(?string $r): bool => $r !== null));

        return ActionResult::make()->replace(
            '#settings-steam-key',
            view('admin-main-settings::steam-key', [
                'result' => [
                    'ok' => $refused === 0,
                    'text' =>
                        count($reasons) > 1 && $refused > 0 && $reason === null
                            ? __('admin-main-settings.steam_key.reserve_bad', ['count' => $refused])
                            : __('admin-main-settings.steam_key.' . self::outcome($reason)),
                ],
            ])->render(),
        );
    }

    /** @param ?string $reason what SteamService::checkKey() answered */
    public static function outcome(?string $reason): string
    {
        return $reason === null ? 'ok' : self::OUTCOMES[$reason] ?? 'unavailable';
    }
}
