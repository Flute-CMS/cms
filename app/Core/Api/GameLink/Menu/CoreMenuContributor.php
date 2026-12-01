<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink\Menu;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\Contracts\LinkMenuContributor;
use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Api\GameLink\LinkChatCommand;

/** The site's own menu entries: profile, how to link, and the settings page modules fill. */
final class CoreMenuContributor implements LinkMenuContributor
{
    public const PROFILE = 'core.profile';
    public const LINK = 'core.link';
    public const SETTINGS = 'core.settings';

    private const LOGIN_BUTTON = 'core.profile.login';

    public function items(MenuContext $context): array
    {
        $user = $context->user;
        $profile = [
            'id' => self::PROFILE,
            'type' => 'page',
            'label' => $context->t('gamelink.menu.profile'),
            'icon' => 'user',
            'items' => $user === null
                ? [[
                    'id' => self::PROFILE . '.none',
                    'type' => 'info',
                    'label' => $context->t('gamelink.menu.not_linked'),
                ]]
                : [
                    [
                        'id' => self::PROFILE . '.account',
                        'type' => 'info',
                        'label' => $context->t('gamelink.menu.account', ['%name%' => $user->name]),
                    ],
                    [
                        'id' => self::PROFILE . '.balance',
                        'type' => 'info',
                        'icon' => 'coins',
                        'label' => $context->t('gamelink.menu.balance', [
                            '%balance%' => number_format($user->balance, 2, '.', ' '),
                            '%currency%' => (string) config('lk.currency_view', ''),
                        ]),
                    ],
                    ...(
                        $context->server->getSetting(LinkAccounts::SETTING_ALLOW_LOGIN)
                            ? [[
                                'id' => self::LOGIN_BUTTON,
                                'type' => 'button',
                                'label' => $context->t('gamelink.menu.login'),
                                'icon' => 'key',
                                'action' => ['type' => 'custom'],
                            ]]
                            : []
                    ),
                ],
        ];

        $items = [$profile];

        if ($user === null) {
            $command = LinkChatCommand::of($context->server->mod);
            $items[] = [
                'id' => self::LINK,
                'type' => 'page',
                'label' => $context->t('gamelink.menu.link'),
                'icon' => 'link',
                'items' => array_map(
                    static fn(int $i, string $text): array => [
                        'id' => self::LINK . '.step' . $i,
                        'type' => 'info',
                        'label' => $text,
                    ],
                    [1, 2, 3],
                    [
                        $context->t('gamelink.menu.link_step1', ['%url%' => (string) url('/')]),
                        $context->t('gamelink.menu.link_step2'),
                        $context->t('gamelink.menu.link_step3', ['%command%' => $command]),
                    ],
                ),
            ];
        }

        $items[] = [
            'id' => self::SETTINGS,
            'type' => 'page',
            'label' => $context->t('gamelink.menu.settings'),
            'icon' => 'gear',
            'items' => [],
        ];

        return $items;
    }

    public function handle(string $itemId, MenuContext $context, array $payload): array
    {
        if ($itemId !== self::LOGIN_BUTTON || $context->user === null) {
            return ['result' => 'error', 'message' => $context->t('gamelink.menu.link_first')];
        }

        try {
            $login = app(LinkAccounts::class)->loginUrl($context->identity, $context->server);
        } catch (ApiException) {
            return ['result' => 'error', 'message' => $context->t('gamelink.menu.login_unavailable')];
        }

        return [
            'message' => $context->t('gamelink.menu.login_ready'),
            'open_url' => ['url' => $login['url'], 'mode' => $context->can('qr') ? 'qr' : 'hint'],
        ];
    }
}
