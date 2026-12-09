<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Support;

use Flute\Admin\Packages\Roles\Support\DiscordProbe;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Auth\SocialAccounts;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Resilience\ProxyUrl;

/** The body of each step of the Discord bot wizard. */
final class DiscordSteps
{
    private const T = 'admin-discord.';

    private const PORTAL = 'https://discord.com/developers/applications';

    /** @return list<Component|Form> */
    public static function app(): array
    {
        $settings = DiscordApi::settings();
        $saved = $settings['application_id'] !== '';

        return [
            self::guide('app', 3, self::PORTAL, __(self::T . 'open_portal')),
            Component::make('copy-row', 'discord-redirect-auth')->props([
                'label' => self::T . 'app.redirect_auth',
                'value' => (string) url('social/Discord'),
            ]),
            Component::make('copy-row', 'discord-redirect-bind')->props([
                'label' => self::T . 'app.redirect_bind',
                'value' => (string) url('profile/social/bind/Discord'),
            ]),
            Form::make('discord-app')
                ->action(self::actionUrl('connectApp'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Input::make('client_id', __(self::T . 'app.client_id'))
                        ->required()
                        ->placeholder(__(self::T . 'app.client_id_placeholder'))
                        ->prop('autocomplete', 'off')
                        ->value($settings['application_id']),
                    Input::make('client_secret', __(self::T . 'app.client_secret'))
                        ->required(!$saved)
                        ->type('password')
                        ->prop('autocomplete', 'new-password')
                        ->help(__(self::T . ( $saved ? 'app.secret_kept' : 'app.secret_help' ))),
                    Component::make('wizard-footer')->props(['label' => self::T . 'app.submit']),
                ]),
        ];
    }

    /** @return list<Component|Form> */
    public static function bot(): array
    {
        $saved = DiscordApi::settings()['token'] !== '';
        $proxy = self::storedProxy();

        return [
            self::guide('bot', 3, self::PORTAL, __(self::T . 'open_portal')),
            Form::make('discord-bot')
                ->action(self::actionUrl('saveBot'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Input::make('token', __(self::T . 'bot.token'))
                        ->type('password')
                        ->prop('autocomplete', 'new-password')
                        ->help(__(self::T . ( $saved ? 'bot.token_kept' : 'bot.token_help' ))),
                    Component::make('disclosure', 'discord-network')
                        ->props(['label' => self::T . 'bot.network', 'open' => $proxy !== ''])
                        ->children([
                            Input::make('proxy', __(self::T . 'bot.proxy'))
                                ->placeholder('socks5://user:pass@1.2.3.4:1080')
                                ->prop('autocomplete', 'off')
                                ->help(__(self::T . 'bot.proxy_help'))
                                ->value(ProxyUrl::withoutPassword($proxy)),
                        ]),
                    Component::make('wizard-footer')->props([
                        'back' => DiscordState::stepUrl('app'),
                        'label' => self::T . 'bot.submit',
                    ]),
                ]),
        ];
    }

    public static function storedProxy(): string
    {
        return (string) SocialNetwork::findOne(['key' => DiscordApi::PROVIDER])?->getProxy();
    }

    /** @return list<Component|Form> */
    public static function server(): array
    {
        $servers = DiscordState::servers();
        $invite = self::guide('server', 2, DiscordState::inviteUrl(), __(self::T . 'server.invite'));

        if ($servers === []) {
            return [
                $invite,
                Component::make('alert', 'discord-no-servers')->props([
                    'variant' => 'warning',
                    'text' => self::T . 'server.none',
                ]),
                Component::make('wizard-footer', 'discord-server-footer')->props([
                    'back' => DiscordState::stepUrl('bot'),
                    'label' => self::T . 'server.recheck',
                    'href' => DiscordState::stepUrl('server'),
                ]),
            ];
        }

        $current = DiscordApi::settings()['guild_id'];

        return [
            $invite,
            Form::make('discord-server')
                ->action(self::actionUrl('saveServer'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Select::make('guild_id', __(self::T . 'server.pick'))
                        ->options($servers)
                        ->required()
                        ->help(__(self::T . 'server.pick_help'))
                        ->value(isset($servers[$current]) ? $current : (string) array_key_first($servers)),
                    Component::make('wizard-footer')->props([
                        'back' => DiscordState::stepUrl('bot'),
                        'label' => 'admin.wizard.continue',
                    ]),
                ]),
        ];
    }

    /** @return list<Component|Form> */
    public static function commands(): array
    {
        return [
            Component::make('copy-row', 'discord-endpoint-url')->props([
                'label' => self::T . 'commands.address',
                'value' => (string) url(DiscordChecks::ENDPOINT),
            ]),
            self::guide('commands', 3, self::PORTAL, __(self::T . 'open_portal')),
            Form::make('discord-commands')
                ->action(self::actionUrl('enableCommands'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Component::make('wizard-footer')->props([
                        'back' => DiscordState::stepUrl('server'),
                        'label' => self::T . 'commands.submit',
                    ]),
                ]),
        ];
    }

    /** @return list<Component> */
    public static function done(): array
    {
        [$tone, $text] = DiscordState::health();

        return [
            Component::make('wizard-done', 'discord-done')
                ->props([
                    'tone' => $tone,
                    'title' => __(self::T . 'done.title', [':bot' => DiscordState::botName()]),
                    'text' => $text,
                    'facts' => [
                        ['label' => self::T . 'done.fact_bot', 'value' => DiscordState::botName() ?: '—'],
                        ['label' => self::T . 'done.fact_server', 'value' => DiscordState::serverName() ?: '—'],
                    ],
                ])
                ->children([
                    self::testButton(),
                    Component::make('button', 'discord-check')->props([
                        'label' => self::T . 'done.check',
                        'variant' => 'secondary',
                        'icon' => 'sl.linear.refresh',
                        'action' => 'check',
                    ]),
                    Component::make('button', 'discord-sync')->props([
                        'label' => self::T . 'done.sync',
                        'variant' => 'secondary',
                        'action' => 'syncCommands',
                    ]),
                    Component::make('button', 'discord-change')->props([
                        'label' => self::T . 'done.change',
                        'variant' => 'ghost',
                        'href' => DiscordState::stepUrl('app'),
                    ]),
                ]),
            ...( $tone === 'success' ? self::rolesHint() : [] ),
            Component::make('wizard-checks', 'discord-checks')->props(['checks' => DiscordChecks::rows()]),
        ];
    }

    /** The test goes to the admin's own linked account, so without one the button links it first. */
    private static function testButton(): Component
    {
        $user = user()->getCurrentUser();
        $canLink =
            $user !== null
            && app(SocialAccounts::class)->externalId($user, DiscordApi::PROVIDER) === null
            && (bool) SocialNetwork::findOne(['key' => DiscordApi::PROVIDER])?->enabled;

        return (
            !$canLink
                ? Component::make('button', 'discord-test')->props([
                    'label' => self::T . 'done.test',
                    'variant' => 'primary',
                    'action' => 'sendTest',
                ])
                : Component::make('button', 'discord-link-me')->props([
                    'label' => self::T . 'done.link_me',
                    'variant' => 'primary',
                    'href' =>
                        (string) url('/profile/social/bind/' . DiscordApi::PROVIDER)
                        . '?return='
                        . rawurlencode(DiscordState::URL . '?step=done'),
                ])
        );
    }

    /** @return list<Component> */
    private static function rolesHint(): array
    {
        if (
            !OnboardingState::hintOpen('discord-roles')
            || !user()->can('admin.roles')
            || ( new DiscordProbe() )->map() !== []
        ) {
            return [];
        }

        return [
            Component::make('hint', 'discord-roles-hint')
                ->props([
                    'key' => 'discord-roles',
                    'icon' => 'sl.linear.users-group-rounded',
                    'title' => self::T . 'hints.roles',
                    'text' => self::T . 'hints.roles_text',
                ])
                ->child(Component::make('button', 'discord-roles-open')->props([
                    'label' => self::T . 'hints.roles_action',
                    'variant' => 'secondary',
                    'href' => (string) url('/admin/roles'),
                ])),
        ];
    }

    private static function guide(string $step, int $lines, string $href, string $label): Component
    {
        $steps = [];
        for ($i = 1; $i <= $lines; $i++) {
            $steps[] = (string) __(self::T . $step . '.how_' . $i);
        }

        return Component::make('raw', 'discord-guide-' . $step)->props([
            'html' => view('admin-discord::guide', ['steps' => $steps, 'href' => $href, 'label' => $label])->render(),
        ]);
    }

    private static function actionUrl(string $action): string
    {
        return (string) url(DiscordState::URL . '?_action=' . $action);
    }
}
