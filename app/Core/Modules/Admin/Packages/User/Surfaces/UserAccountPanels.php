<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Surfaces;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Flute\Admin\Packages\User\Support\SocialLinkParser;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Table;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;

/**
 * Security and social panels of an account, built from kit components shared by every host.
 */
final class UserAccountPanels
{
    /**
     * @return list<Component>
     */
    public static function security(User $user, string $resetAction): array
    {
        $password = Component::make('card', 'user-password-card')
            ->props([
                'title' => 'admin-users.sections.reset_password',
                'description' => 'admin-users.sections.reset_password_desc',
            ])
            ->children([
                Form::make('user-reset-password-form')
                    ->action($resetAction)
                    ->method('post')
                    ->dirtyGuard(false)
                    ->fields([
                        Input::make('password', __('admin-users.fields.password.label'))
                            ->type('password')
                            ->required()
                            ->placeholder(__('admin-users.fields.password.placeholder')),
                        Input::make('password_confirmation', __('admin-users.fields.password.confirm_label'))
                            ->type('password')
                            ->required()
                            ->placeholder(__('admin-users.fields.password.confirm_placeholder'))
                            ->help('admin-users.sections.reset_password_help'),
                        Component::make('button', 'user-reset-password-submit')->props([
                            'type' => 'submit',
                            'variant' => 'secondary',
                            'icon' => 'sl.linear.key',
                            'label' => 'admin-users.buttons.reset_password',
                        ]),
                    ]),
            ]);

        if (!$user->hasTwoFactorEnabled() || user()->getCurrentUser()?->id === $user->id) {
            return [$password];
        }

        $twoFactor = Component::make('card', 'user-two-factor-card')
            ->props([
                'title' => 'admin-players.two_factor',
                'description' => 'admin-users.sections.two_factor_reset_desc',
            ])
            ->children([
                Component::make('button', 'user-reset-two-factor')->props([
                    'variant' => 'warning',
                    'size' => 'small',
                    'icon' => 'sl.linear.shield-warning',
                    'label' => 'admin-users.buttons.reset_two_factor',
                    'action' => 'resetUserTwoFactor',
                    'rowId' => $user->id,
                    'confirm' => 'admin-users.confirms.reset_two_factor',
                ]),
            ]);

        return [$password, $twoFactor];
    }

    /**
     * @return list<Component>
     */
    public static function sessions(User $user): array
    {
        return [self::sessionsCard($user, user()->getCurrentUser()?->id === $user->id)];
    }

    /**
     * @return list<Component>
     */
    public static function socials(User $user, string $addAction): array
    {
        $rows = [];
        foreach ($user->socialNetworks as $network) {
            $rows[] = [
                'id' => $network->id,
                'userId' => $user->id,
                'network' => $network->socialNetwork->key ?? '—',
                'icon' => $network->socialNetwork->icon ?? '',
                'target' => $network->name ?: $network->value,
                'url' => $network->url,
                'hidden' => $network->hidden,
                'linkedAt' => self::moment($network->linkedAt),
            ];
        }

        return [
            Component::make('card', 'user-socials-card')
                ->props(['title' => 'admin-users.tabs.social_networks'])
                ->children([
                    Table::make('user-socials-table')
                        ->rows($rows)
                        ->total(count($rows))
                        ->footer(false)
                        ->columns([
                            Column::make('network', 'admin-users.table.social_network')
                                ->view('admin-users::cells.social-network')
                                ->width('26%'),
                            Column::make('target', 'admin-users.table.value')->view('admin-users::cells.social-target'),
                            Column::make('linkedAt', 'admin-users.table.link_date')->width('180px'),
                            Column::make('actions', 'admin-users.table.actions')
                                ->view('admin-users::cells.social-actions')
                                ->align('right')
                                ->width('120px'),
                        ])
                        ->emptyText('admin-users.sections.socials_empty')
                        ->prop('emptyIcon', 'sl.linear.share'),

                    // Links are parsed for known sites only; any other network is picked from the installed drivers.
                    Form::make('user-add-social-form')
                        ->action($addAction)
                        ->method('post')
                        ->dirtyGuard(false)
                        ->fields([
                            Component::make('grid', 'user-social-grid')
                                ->props(['columns' => 2])
                                ->children([
                                    Select::make('socialNetwork', __('admin-users.fields.social_network.label'))
                                        ->remote('socials')
                                        ->options(self::socialOptions())
                                        ->optionsMeta(self::socialOptionsMeta())
                                        ->allowEmpty()
                                        ->placeholder(__('admin-users.fields.social_network.auto')),
                                    Input::make('url', __('admin-users.fields.social_link.label'))
                                        ->required()
                                        ->placeholder(__('admin-users.fields.social_link.placeholder')),
                                ]),
                            Component::make('raw', 'user-social-hint')->props([
                                'html' =>
                                    '<p class="flute-field__help">'
                                        . e(__('admin-users.fields.social_link.help', ['list' => implode(
                                            ', ',
                                            SocialLinkParser::supported(),
                                        )]))
                                        . '</p>',
                            ]),
                            Component::make('button', 'user-add-social-submit')->props([
                                'type' => 'submit',
                                'variant' => 'secondary',
                                'icon' => 'sl.linear.add-circle',
                                'label' => 'admin-users.buttons.add_social',
                            ]),
                        ]),
                ]),
        ];
    }

    private static function sessionsCard(User $user, bool $isSelf): Component
    {
        $rows = [];
        foreach ($user->userDevices as $device) {
            $rows[] = [
                'id' => $device->id,
                'userId' => $user->id,
                'device' => $device->deviceDetails,
                'ip' => $device->ip,
                'lastUsedAt' => self::moment($device->lastUsedAt),
            ];
        }

        $children = [
            Table::make('user-sessions-table')
                ->rows($rows)
                ->total(count($rows))
                ->footer(false)
                ->columns([
                    Column::make('device', 'admin-users.table.device'),
                    Column::make('ip', 'admin-users.table.ip')->copyable()->width('22%'),
                    Column::make('lastUsedAt', 'admin-users.table.last_login')->width('180px'),
                    Column::make('actions', 'admin-users.table.actions')
                        ->view('admin-users::cells.session-actions')
                        ->align('right')
                        ->width('80px'),
                ])
                ->emptyText('admin-users.sections.sessions_empty')
                ->prop('emptyIcon', 'sl.linear.smartphone'),
        ];

        if (!$isSelf && $rows !== []) {
            $children[] = Component::make('button', 'user-clear-sessions')->props([
                'variant' => 'warning',
                'size' => 'small',
                'icon' => 'sl.linear.logout-2',
                'label' => 'admin-users.buttons.clear_sessions',
                'action' => 'clearUserSessions',
                'rowId' => $user->id,
                'confirm' => 'admin-users.confirms.clear_sessions',
            ]);
        }

        return Component::make('card', 'user-sessions-card')
            ->props(['title' => 'admin-users.tabs.sessions'])
            ->children($children);
    }

    /**
     * @return array<int, string>
     */
    private static function socialOptions(): array
    {
        $options = [];
        foreach (self::installedNetworks() as $network) {
            $options[(string) $network->id] = (string) $network->key;
        }

        return $options;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private static function socialOptionsMeta(): array
    {
        $meta = [];
        foreach (self::installedNetworks() as $network) {
            $data = ['item' => $network, 'text' => (string) $network->key, 'value' => (string) $network->id];

            $meta[(string) $network->id] = [
                'text' => (string) $network->key,
                'optionHtml' => (string) view('admin::partials.select.social-option', $data)->toHtml(),
                'itemHtml' => (string) view('admin::partials.select.social-item', $data)->toHtml(),
            ];
        }

        return $meta;
    }

    /**
     * @return list<SocialNetwork>
     */
    private static function installedNetworks(): array
    {
        $networks = [...SocialNetwork::findAll()];
        usort(
            $networks,
            static fn(SocialNetwork $a, SocialNetwork $b): int => (
                [!$a->enabled, mb_strtolower($a->key)] <=> [!$b->enabled, mb_strtolower($b->key)]
            ),
        );

        return $networks;
    }

    private static function moment(?DateTimeInterface $date): string
    {
        if ($date === null) {
            return '—';
        }

        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone((string) config('app.timezone', 'UTC')))
            ->format('d.m.Y H:i');
    }
}
