<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Telegram\Pages;

use Flute\Admin\Packages\Telegram\Handlers\ConnectTelegramAction;
use Flute\Admin\Packages\Telegram\Handlers\RecheckTelegramAction;
use Flute\Admin\Packages\Telegram\Handlers\SaveTelegramLoginAction;
use Flute\Admin\Packages\Telegram\Handlers\SendTelegramTestAction;
use Flute\Admin\Packages\Telegram\Handlers\SyncTelegramCommandsAction;
use Flute\Admin\Packages\Telegram\Support\TelegramChecks;
use Flute\Admin\Packages\Telegram\Support\TelegramState;
use Flute\Admin\Packages\Telegram\Surfaces\TelegramDisconnectSurface;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Resilience\ProxyUrl;

/**
 * Telegram bot setup wizard; every mutation is a POST action and the token is never rendered back.
 */
final class TelegramSetupPage extends Page
{
    private const T = 'admin-telegram.';

    public function title(): ?string
    {
        return self::T . 'title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $step = (string) $ctx->input('step', TelegramState::connected() ? 'done' : 'bot');
        if (!TelegramState::connected() || !in_array($step, ['bot', 'setup', 'login', 'done'], true)) {
            $step = 'bot';
        }
        $bot = TelegramState::bot();

        [$heading, $lead, $body] = match ($step) {
            'setup' => [self::T . 'setup.title', self::T . 'setup.lead', $this->setupStep()],
            'login' => [self::T . 'login.title', self::T . 'login.lead', $this->loginStep($bot)],
            'done' => [null, null, $this->doneStep($bot)],
            default => [self::T . 'bot.title', self::T . 'bot.lead', $this->botStep($bot)],
        };

        $children = $heading !== null
            ? [Component::make('wizard-heading')->props(['title' => $heading, 'lead' => $lead])]
            : [];
        $linked = TelegramState::connected();

        return Schema::make([
            Component::make('wizard', 'telegram-setup')
                ->props([
                    'title' => self::T . 'title',
                    'docs' => 'integrations/bots#telegram',
                    'tabs' => HubTabs::bots($ctx)?->getProp('tabs') ?? [],
                    'exitUrl' => (string) url('/admin/main-settings#notifications'),
                    'current' => $step,
                    'steps' => [
                        ['key' => 'bot', 'label' => self::T . 'steps.bot', 'href' => TelegramState::stepUrl('bot')],
                        [
                            'key' => 'setup',
                            'label' => self::T . 'steps.setup',
                            'href' => $linked ? TelegramState::stepUrl('setup') : null,
                        ],
                        [
                            'key' => 'login',
                            'label' => self::T . 'steps.login',
                            'href' => $linked ? TelegramState::stepUrl('login') : null,
                        ],
                        ['key' => 'done', 'label' => self::T . 'steps.done'],
                    ],
                ])
                ->children(array_merge($children, $body)),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(
                ActionDescriptor::make('connect')
                    ->authorize('admin.boss')
                    ->requiresElevation()
                    ->handler(ConnectTelegramAction::class),
            )
            ->register(
                ActionDescriptor::make('recheck')->authorize('admin.boss')->handler(RecheckTelegramAction::class),
            )
            ->register(
                ActionDescriptor::make('saveLogin')
                    ->authorize('admin.boss')
                    // A pasted client secret is a credential; flipping the switch alone is not.
                    ->requiresElevation(
                        static fn(PageContext $c): bool => trim((string) $c->input('secret', '')) !== '',
                    )
                    ->handler(SaveTelegramLoginAction::class),
            )
            ->register(
                ActionDescriptor::make('sendTest')->authorize('admin.boss')->handler(SendTelegramTestAction::class),
            )
            ->register(
                ActionDescriptor::make('syncCommands')
                    ->authorize('admin.boss')
                    ->handler(SyncTelegramCommandsAction::class),
            );
    }

    /** @return list<Component|Form> */
    private function botStep(string $bot): array
    {
        $proxy = (string) config('app.telegram_proxy', '');
        $apiUrl = (string) config('app.telegram_api_url', '');

        return [
            Component::make('raw', 'telegram-botfather')->props([
                'html' => view('admin-telegram::botfather')->render(),
            ]),
            Form::make('telegram-bot')
                ->action(self::actionUrl('connect'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Input::make('token', __(self::T . 'bot.token'))
                        ->type('password')
                        ->required($bot === '')
                        ->placeholder('123456789:AAH…')
                        ->prop('autocomplete', 'off')
                        ->help(
                            $bot !== ''
                                ? __(self::T . 'bot.token_replace', [':bot' => $bot])
                                : __(self::T . 'bot.token_help'),
                        ),
                    Component::make('disclosure', 'telegram-network')
                        ->props(['label' => self::T . 'network.title', 'open' => $proxy !== '' || $apiUrl !== ''])
                        ->children([
                            Input::make('proxy', __(self::T . 'network.proxy'))
                                ->placeholder('socks5://user:pass@1.2.3.4:1080')
                                ->prop('autocomplete', 'off')
                                ->help(__(self::T . 'network.proxy_help'))
                                ->value(ProxyUrl::withoutPassword($proxy)),
                            Input::make('api_url', __(self::T . 'network.api_url'))
                                ->placeholder('https://api.telegram.org')
                                ->prop('autocomplete', 'off')
                                ->help(__(self::T . 'network.api_url_help'))
                                ->value($apiUrl),
                        ]),
                    Component::make('wizard-footer')->props(['label' => self::T . 'bot.submit']),
                ]),
        ];
    }

    /** @return list<Component> */
    private function setupStep(): array
    {
        return [
            Component::make('wizard-checks', 'telegram-checks')->props(['checks' => TelegramChecks::rows()]),
            Component::make('stack')
                ->props(['direction' => 'horizontal'])
                ->child(Component::make('button', 'telegram-recheck')->props([
                    'label' => self::T . 'done.recheck',
                    'variant' => 'secondary',
                    'size' => 'small',
                    'icon' => 'sl.linear.refresh',
                    'action' => 'recheck',
                ])),
            Component::make('wizard-footer', 'telegram-setup-footer')->props([
                'back' => TelegramState::stepUrl('bot'),
                'href' => TelegramState::stepUrl('login'),
            ]),
        ];
    }

    /** @return list<Form> */
    private function loginStep(string $bot): array
    {
        $saved = trim((string) ( TelegramState::login()?->getSettings()['keys']['secret'] ?? '' )) !== '';
        // An Allowed URL in BotFather is an origin, scheme included.
        $origin = (string) preg_replace('#^(https?://[^/]+).*$#', '$1', (string) url('/'));

        return [
            Form::make('telegram-login')
                ->action(self::actionUrl('saveLogin'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    SwitchField::make('login', __(self::T . 'login.switch'))
                        ->help(__(self::T . 'login.switch_help'))
                        ->value(TelegramState::loginEnabled()),
                    Component::make('when')
                        ->props(['field' => 'login'])
                        ->children([
                            Component::make('copy-row', 'telegram-domain')->props([
                                'label' => self::T . 'login.domain',
                                'value' => $origin,
                                'hint' => __(self::T . 'login.domain_help', [':bot' => $bot]),
                            ]),
                            Input::make('secret', __(self::T . 'login.secret'))
                                ->type('password')
                                ->prop('autocomplete', 'off')
                                ->help(__(self::T . 'login.secret_help', [':bot' => $bot])
                                    . ( $saved ? ' ' . __(self::T . 'login.secret_saved') : '' )),
                            Component::make('copy-row', 'telegram-callback')->props([
                                'label' => 'admin-social.fields.redirect_uri.auth',
                                'value' => (string) url('social/Telegram'),
                            ]),
                            Component::make('copy-row', 'telegram-callback-bind')->props([
                                'label' => 'admin-social.fields.redirect_uri.bind',
                                'value' => (string) url('profile/social/bind/Telegram'),
                            ]),
                        ]),
                    Component::make('wizard-footer')->props([
                        'back' => TelegramState::stepUrl('setup'),
                        'label' => self::T . 'login.submit',
                    ]),
                ]),
        ];
    }

    /** @return list<Component> */
    private function doneStep(string $bot): array
    {
        [$tone, $text] = TelegramState::health();
        $me = TelegramState::me();
        $updates = TelegramState::updates();

        $actions = $me === 'linked'
            ? [Component::make('button', 'telegram-test')->props([
                'label' => self::T . 'done.test',
                'variant' => 'primary',
                'action' => 'sendTest',
            ])]
            : [Component::make('raw', 'telegram-link-me')->props([
                'html' => view('admin-telegram::link-me', ['pending' => $me === 'pending'])->render(),
            ])];

        return [
            Component::make('wizard-done', 'telegram-done')
                ->props([
                    'tone' => $tone,
                    'title' => __(self::T . 'done.title', [':bot' => $bot]),
                    'text' => $text,
                    'action' => $tone === 'success'
                        ? null
                        : ['label' => self::T . 'done.recheck', 'href' => TelegramState::stepUrl('setup')],
                    'facts' => [
                        ['label' => self::T . 'done.fact_bot', 'value' => '@' . $bot],
                        [
                            'label' => self::T . 'done.fact_updates',
                            'value' => $updates !== '' ? __(self::T . 'done.updates_' . $updates) : '—',
                        ],
                        [
                            'label' => self::T . 'done.fact_login',
                            'value' => __(self::T . 'done.' . ( TelegramState::loginEnabled() ? 'on' : 'off' )),
                        ],
                        ['label' => self::T . 'done.fact_me', 'value' => __(self::T . 'me.' . $me)],
                    ],
                ])
                ->children([
                    ...$actions,
                    Component::make('button', 'telegram-commands')->props([
                        'label' => self::T . 'done.commands',
                        'variant' => 'secondary',
                        'action' => 'syncCommands',
                    ]),
                    Component::make('button', 'telegram-settings')->props([
                        'label' => self::T . 'done.settings',
                        'variant' => 'secondary',
                        'href' => (string) url('/admin/main-settings#notifications'),
                    ]),
                    Component::make('button', 'telegram-disconnect')->props([
                        'label' => self::T . 'done.disconnect',
                        'variant' => 'ghost',
                        'surface' => TelegramDisconnectSurface::ID,
                    ]),
                ]),
        ];
    }

    private static function actionUrl(string $action): string
    {
        return (string) url(TelegramState::URL . '?_action=' . $action);
    }
}
