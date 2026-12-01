<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Api\GameLink\Contracts\LinkMenuContributor;
use Flute\Core\Api\GameLink\Menu\MenuContext;

/** Menu contributor used by GameLinkIntegrationTest: a shop page, a nested toggle, guarded buttons. */
final class GameLinkTestMenuContributor implements LinkMenuContributor
{
    public function items(MenuContext $context): array
    {
        return [
            [
                'id' => 'test.shop',
                'type' => 'page',
                'label' => 'Shop',
                'image' => 'https://example.test/shop.png',
                'description' => '<b>Shop</b> description',
                'items' => [
                    [
                        'id' => 'test.buy',
                        'type' => 'button',
                        'label' => 'VIP for 30 days',
                        'price' => ['amount' => 10, 'currency' => 'FC'],
                        'action' => [
                            'type' => 'charge_and_deliver',
                            'amount' => 10,
                            'commands' => ['give {player} vip'],
                        ],
                    ],
                    [
                        'id' => 'test.locked',
                        'type' => 'button',
                        'label' => 'Locked',
                        'disabled' => true,
                        'reason' => 'Level 10',
                        'action' => ['type' => 'command', 'commands' => ['say no']],
                    ],
                    [
                        'id' => 'test.reset',
                        'type' => 'button',
                        'label' => 'Reset',
                        'action' => [
                            'type' => 'confirm',
                            'text' => 'Sure?',
                            'then' => [
                                'type' => 'link_action',
                                'action' => 'message.player',
                                'args' => ['text' => 'reset'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'test.toggle',
                'type' => 'toggle',
                'parent' => 'core.settings',
                'label' => 'Sounds',
                'value' => false,
            ],
        ];
    }

    public function handle(string $itemId, MenuContext $context, array $payload): array
    {
        return ['refresh' => $itemId === 'test.toggle'];
    }
}
