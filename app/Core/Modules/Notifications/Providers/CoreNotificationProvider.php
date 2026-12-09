<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Providers;

use Flute\Core\Modules\Notifications\Contracts\NotificationTemplateProviderInterface;

class CoreNotificationProvider implements NotificationTemplateProviderInterface
{
    public function getModuleName(): string
    {
        return 'core';
    }

    public function getNotificationTemplates(): array
    {
        return [
            [
                'key' => 'core.welcome',
                'title' => 'notification-templates.welcome.title',
                'content' => 'notification-templates.welcome.content',
                'icon' => 'tb.outline.hand-stop',
                'channels' => ['inapp', 'email'],
                'variables' => [
                    'name' => 'notification-templates.vars.name',
                ],
                'priority' => 10,
            ],
            [
                'key' => 'core.new_device_login',
                'title' => 'notification-templates.new_device_login.title',
                'content' => 'notification-templates.new_device_login.content',
                'icon' => 'sl.linear.smartphone',
                'channels' => ['inapp', 'email'],
                'variables' => [
                    'ip' => 'notification-templates.vars.ip',
                    'device' => 'notification-templates.vars.device',
                    'time' => 'notification-templates.vars.time',
                ],
                'priority' => 20,
            ],
            [
                'key' => 'core.password_changed',
                'title' => 'notification-templates.password_changed.title',
                'content' => 'notification-templates.password_changed.content',
                'icon' => 'sl.linear.lock',
                'channels' => ['inapp', 'email'],
                'variables' => [
                    'time' => 'notification-templates.vars.time',
                ],
                'priority' => 30,
            ],
            [
                'key' => 'core.owner_recovered',
                'title' => 'notification-templates.owner_recovered.title',
                'content' => 'notification-templates.owner_recovered.content',
                'icon' => 'sl.linear.shield-warning',
                'channels' => ['inapp', 'email'],
                'variables' => [
                    'account' => 'notification-templates.vars.account',
                    'ip' => 'notification-templates.vars.ip',
                    'time' => 'notification-templates.vars.time',
                ],
                'priority' => 31,
                'permission' => 'admin.boss',
            ],

            [
                'key' => 'core.payment_success',
                'title' => 'notification-templates.payment_success.title',
                'content' => 'notification-templates.payment_success.content',
                'icon' => 'sl.linear.check-circle',
                'channels' => ['inapp', 'email'],
                'variables' => [
                    'amount' => 'notification-templates.vars.amount',
                    'gateway' => 'notification-templates.vars.gateway',
                    'transaction_id' => 'notification-templates.vars.transaction_id',
                ],
                'components' => [
                    [
                        'type' => 'actions',
                        'buttons' => [
                            [
                                'label' => 'notification-templates.payment_success.view_history',
                                'type' => 'primary',
                                'url' => '/profile/settings#payments',
                            ],
                        ],
                    ],
                ],
                'priority' => 40,
            ],
            [
                'key' => 'core.balance_topup',
                'title' => 'notification-templates.balance_topup.title',
                'content' => 'notification-templates.balance_topup.content',
                'icon' => 'sl.linear.wallet',
                'channels' => ['inapp'],
                'variables' => [
                    'amount' => 'notification-templates.vars.amount',
                    'balance' => 'notification-templates.vars.balance',
                ],
                'priority' => 50,
            ],
            [
                'key' => 'core.balance_transfer_received',
                'title' => 'notification-templates.balance_transfer_received.title',
                'content' => 'notification-templates.balance_transfer_received.content',
                'icon' => 'sl.linear.hand-money',
                'channels' => ['inapp'],
                'variables' => [
                    'amount' => 'notification-templates.vars.amount',
                    'sender' => 'notification-templates.vars.sender',
                ],
                'priority' => 51,
            ],
            [
                'key' => 'core.payment_refunded',
                'title' => 'notification-templates.payment_refunded.title',
                'content' => 'notification-templates.payment_refunded.content',
                'icon' => 'sl.linear.undo-left-round',
                'channels' => ['inapp'],
                'variables' => [
                    'amount' => 'notification-templates.vars.amount',
                    'transaction_id' => 'notification-templates.vars.transaction_id',
                ],
                'priority' => 53,
            ],
            [
                'key' => 'core.purchases_unblocked',
                'title' => 'notification-templates.purchases_unblocked.title',
                'content' => 'notification-templates.purchases_unblocked.content',
                'icon' => 'sl.linear.lock-unlocked',
                'channels' => ['inapp'],
                'variables' => [],
                'priority' => 52,
            ],
            [
                'key' => 'core.invoice_created',
                'title' => 'notification-templates.invoice_created.title',
                'content' => 'notification-templates.invoice_created.content',
                'icon' => 'sl.linear.bill-list',
                'channels' => ['inapp'],
                'variables' => [
                    'amount' => 'notification-templates.vars.amount',
                    'gateway' => 'notification-templates.vars.gateway',
                    'transaction_id' => 'notification-templates.vars.transaction_id',
                ],
                'components' => [
                    [
                        'type' => 'actions',
                        'buttons' => [
                            [
                                'label' => 'notification-templates.invoice_created.pay_now',
                                'type' => 'primary',
                                'url' => '/payment/{transaction_id}',
                                'target' => '_blank',
                            ],
                        ],
                    ],
                ],
                'priority' => 45,
            ],

            [
                'key' => 'core.email_verified',
                'title' => 'notification-templates.email_verified.title',
                'content' => 'notification-templates.email_verified.content',
                'icon' => 'sl.linear.verified-check',
                'channels' => ['inapp'],
                'variables' => [],
                'priority' => 60,
            ],
            [
                'key' => 'core.grant_expiring',
                'title' => 'notification-templates.grant_expiring.title',
                'content' => 'notification-templates.grant_expiring.content',
                'icon' => 'sl.linear.hourglass-line',
                'channels' => ['inapp', 'email'],
                'variables' => [
                    'item' => 'notification-templates.vars.item',
                    'date' => 'notification-templates.vars.date',
                ],
                'priority' => 70,
            ],
            [
                'key' => 'core.grant_expired',
                'title' => 'notification-templates.grant_expired.title',
                'content' => 'notification-templates.grant_expired.content',
                'icon' => 'sl.linear.hourglass',
                'channels' => ['inapp', 'email'],
                'variables' => [
                    'item' => 'notification-templates.vars.item',
                    'date' => 'notification-templates.vars.date',
                ],
                'priority' => 75,
            ],
            [
                'key' => 'core.data_export_ready',
                'title' => 'notification-templates.data_export_ready.title',
                'content' => 'notification-templates.data_export_ready.content',
                'icon' => 'sl.linear.download-minimalistic',
                'channels' => ['inapp', 'email'],
                'variables' => [
                    'url' => 'notification-templates.vars.url',
                ],
                'components' => [
                    [
                        'type' => 'actions',
                        'buttons' => [
                            [
                                'label' => 'notification-templates.data_export_ready.download',
                                'type' => 'primary',
                                'url' => '{url}',
                            ],
                        ],
                    ],
                ],
                'priority' => 80,
            ],
        ];
    }
}
