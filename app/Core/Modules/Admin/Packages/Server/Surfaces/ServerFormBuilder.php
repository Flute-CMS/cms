<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Admin\UI\Form\Fields\CheckBox;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Repeater;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Onboarding\Docs;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Admin\UI\Support\IconPackField;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\GameCatalog;
use Flute\Core\Servers\ConnectAddresses;
use Flute\Core\Servers\RankPack;
use Flute\Core\Support\IconPacks\IconPack;

/**
 * Server field groups shared by the edit form and the add wizard, so both write the keys ServerSaver reads.
 */
final class ServerFormBuilder
{
    public const FORM_ID = 'server-form';

    /** Mods that use a rank pack (stats plugins show ranks next to players). */
    public const RANKED_MODS = ['730', '240', '10', 'all_hl_games_mods', 'xash3d'];

    /** @param bool $withSubmit false on a page, where the shared unsaved-changes bar saves the form */
    public static function form(Server $server, string $action, bool $withSubmit = true): Form
    {
        // Game options follow the game select live; the disclosure itself only
        // exists while the saved game has any (no empty "Game options" fold).
        $gameOptions = self::gameFields((string) $server->mod) === []
            ? []
            : [
                Component::make('disclosure', self::FORM_ID . '-game')
                    ->props(['label' => 'admin-server.add.game_options'])
                    ->children([
                        Component::make('when', self::FORM_ID . '-ranked')
                            ->props(['field' => 'mod', 'value' => implode(',', self::RANKED_MODS)])
                            ->children(self::ranksFields($server)),
                        Component::make('when', self::FORM_ID . '-scpsl')
                            ->props(['field' => 'mod', 'value' => 'scpsl'])
                            ->children(self::scpslFields($server)),
                    ]),
            ];

        return Form::make(self::FORM_ID)
            ->action($action)
            ->method('post')
            ->fields([
                Component::make('grid', self::FORM_ID . '-id')
                    ->props(['columns' => 2])
                    ->children([self::nameField($server->name), self::modField($server->mod)]),
                ...self::connectionFields($server),
                Component::make('when', self::FORM_ID . '-token')
                    ->props(['field' => 'mod', 'value' => implode(',', GameCatalog::keysWithToken())])
                    ->children([
                        self::tokenField($server),
                        ...self::clearBox(
                            'settings__' . GameCatalog::TOKEN_SETTING,
                            $server->getSetting(GameCatalog::TOKEN_SETTING),
                        ),
                    ]),
                self::enabledField($server->enabled),
                ...$gameOptions,
                Hidden::make('id')->value((string) $server->id),
                ...(
                    $withSubmit
                        ? [Component::make('button', self::FORM_ID . '-submit')->props([
                            'type' => 'submit',
                            'variant' => 'primary',
                            'icon' => 'sl.linear.diskette',
                            'label' => 'def.save',
                        ])]
                        : []
                ),
            ])
            ->rules([
                'name' => ['required', 'max:255'],
                'address' => ['required', 'max:255'],
                'mod' => ['required'],
            ]);
    }

    public static function nameField(string $value = ''): Input
    {
        return Input::make('name', __('admin-server.fields.name.label'))
            ->type('text')
            ->placeholder(__('admin-server.fields.name.placeholder'))
            ->value($value)
            ->required();
    }

    /** The token or password the game's status API needs (`GameCatalog::token()`); kept when left empty. */
    public static function tokenField(?Server $server): Input
    {
        $saved = (string) ( $server?->getSetting(GameCatalog::TOKEN_SETTING) ?? '' );

        return Input::make('settings__' . GameCatalog::TOKEN_SETTING, __('admin-server.fields.query_token.label'))
            ->type('password')
            ->placeholder($saved !== '' ? __('admin-server.add.rcon_keep') : '')
            ->help(__('admin-server.fields.query_token.help'));
    }

    public static function enabledField(bool $value = true): SwitchField
    {
        return SwitchField::make('enabled', __('admin-server.fields.enabled.label'))
            ->help(__('admin-server.fields.enabled.help'))
            ->value($value);
    }

    /**
     * @param array<string, mixed> $draft wizard draft values (override the server's)
     * @return list<CheckBox|Component|Input>
     */
    public static function connectionFields(?Server $server, array $draft = []): array
    {
        $value = static fn(string $key, mixed $fallback): string => (string) ( $draft[$key] ?? $fallback ?? '' );
        $port = GameCatalog::defaultPort($value('mod', $server?->mod));
        $ip = $value('ip', $server?->ip);

        return [
            // One "host:port" field here and in the add wizard; the handlers split it.
            Input::make('address', __('admin-server.add.address.label'))
                ->placeholder('203.0.113.10:' . $port)
                ->help(__('admin-server.add.address.help', ['%port%' => $port]))
                ->value($ip !== '' ? $ip . ':' . $value('port', $server->port ?? $port) : '')
                ->required()
                ->requiredMessage(__('admin-server.add.address.required', ['%example%' => '203.0.113.10:' . $port])),
            Input::make('rcon', __('admin-server.fields.rcon.label'))
                ->type('password')
                ->placeholder(
                    (string) ( $draft['rcon'] ?? $server->rcon ?? '' ) !== ''
                        ? __('admin-server.add.rcon_keep')
                        : __('admin-server.fields.rcon.placeholder'),
                )
                ->help(__('admin-server.fields.rcon.help')),
            ...self::clearBox('rcon', $server?->rcon),
            Component::make('disclosure', self::FORM_ID . '-more')
                ->props(['label' => 'def.more_options'])
                ->children([
                    Component::make('grid', self::FORM_ID . '-ports')
                        ->props(['columns' => 2])
                        ->children([
                            Input::make('settings__query_port', __('admin-server.fields.query_port.label'))
                                ->type('number')
                                ->placeholder('27015')
                                ->help(__('admin-server.fields.query_port.help'))
                                ->value($value('settings__query_port', $server?->getSetting('query_port'))),
                            Input::make('settings__rcon_port', __('admin-server.fields.rcon_port.label'))
                                ->type('number')
                                ->placeholder('27015')
                                ->help(__('admin-server.fields.rcon_port.help'))
                                ->value($value('settings__rcon_port', $server?->getSetting('rcon_port'))),
                        ]),
                    Input::make('display_ip', __('admin-server.fields.display_ip.label'))
                        ->type('text')
                        ->placeholder(__('admin-server.fields.display_ip.placeholder'))
                        ->help(__('admin-server.fields.display_ip.help'))
                        ->value($value('display_ip', $server?->display_ip)),
                ]),
            ...self::proxyFields($server),
        ];
    }

    /**
     * @return list<Component>
     */
    public static function proxyFields(?Server $server): array
    {
        if ($server === null || !isset($server->id)) {
            return [];
        }

        return [
            Component::make('disclosure', self::FORM_ID . '-proxies')
                ->props([
                    'label' => 'admin-server.fields.proxies.title',
                    'hint' => 'admin-server.fields.proxies.about',
                    'open' => ( $server->proxies ?? [] ) !== [],
                ])
                ->children([
                    Repeater::make('proxies', __('admin-server.fields.proxies.label'))
                        ->props(self::proxyProps())
                        ->help(__('admin-server.fields.proxies.help'))
                        ->value($server->proxies ?? []),
                    Input::make('settings__check_url', __('admin-server.fields.check_url.label'))
                        ->type('url')
                        ->placeholder('https://ru.example.com/ping')
                        ->help(__('admin-server.fields.check_url.help'))
                        ->value((string) ( $server->getSetting('check_url') ?? '' )),
                    Component::make('link', self::FORM_ID . '-proxies-docs')->props([
                        'label' => 'admin-server.fields.proxies.docs',
                        'href' => Docs::url('servers/server-settings#proxies'),
                        'icon' => 'sl.linear.book',
                        'target' => '_blank',
                    ]),
                ]),
        ];
    }

    /** @return array<string, mixed> props of the spare-address repeater; the saver parses with the same */
    public static function proxyProps(): array
    {
        return [
            'maxRows' => 10,
            'spare' => 1,
            'addLabel' => 'admin-server.fields.proxies.add',
            'emptyLabel' => 'admin-server.fields.proxies.empty',
            'columns' => [
                [
                    'key' => 'address',
                    'label' => 'admin-server.fields.proxies.address',
                    'type' => 'text',
                    'required' => true,
                    'unique' => true,
                    'maxlength' => 120,
                    'pattern' => ConnectAddresses::ADDRESS_PATTERN,
                    'placeholder' => 'proxy.example.com:27015',
                    'width' => 3,
                ],
                [
                    'key' => 'label',
                    'label' => 'admin-server.fields.proxies.name',
                    'type' => 'text',
                    'translatable' => true,
                    'maxlength' => 40,
                    'placeholder' => 'admin-server.fields.proxies.name_placeholder',
                    'width' => 2,
                ],
                [
                    'key' => 'countries',
                    'label' => 'admin-server.fields.proxies.countries',
                    'type' => 'text',
                    'maxlength' => 120,
                    'pattern' => ConnectAddresses::COUNTRIES_PATTERN,
                    'placeholder' => 'RU, KZ, BY',
                    'width' => 2,
                ],
                [
                    'key' => 'check',
                    'label' => 'admin-server.fields.proxies.check',
                    'type' => 'text',
                    'maxlength' => 255,
                    'pattern' => ConnectAddresses::CHECK_PATTERN,
                    'placeholder' => 'https://proxy.example.com/ping',
                    'width' => 3,
                ],
            ],
        ];
    }

    /**
     * Game options for a known mod; empty when the game has none, so the step shows no empty disclosure.
     *
     * @return list<Component|Input|Select|SwitchField>
     */
    public static function gameFields(string $mod): array
    {
        return match (true) {
            in_array($mod, self::RANKED_MODS, true) => self::ranksFields(null),
            $mod === 'scpsl' => self::scpslFields(null),
            default => [],
        };
    }

    /**
     * @return array<string, string>
     */
    public static function gameOptions(): array
    {
        $options = ['' => __('admin-server.fields.mod.placeholder')];
        foreach (ServerGames::options() as $appId => $label) {
            $options[(string) $appId] = $label;
        }

        return $options;
    }

    private static function modField(string $value): Select
    {
        return Select::make('mod', __('admin-server.fields.mod.label'))
            ->options(self::gameOptions())
            ->value($value)
            ->required();
    }

    /**
     * @return list<Component|Select|SwitchField>
     */
    private static function ranksFields(?Server $server): array
    {
        $premier = SwitchField::make('ranks_premier', __('admin-server.fields.ranks_premier.label'))
            ->help(__('admin-server.fields.ranks_premier.help'))
            ->value((bool) ( $server->ranks_premier ?? false ));

        $picked = request()->query->get('ranks');
        $packFields = Component::make('when', self::FORM_ID . '-ranks-pack')
            ->props(['field' => 'ranks_premier', 'value' => '0'])
            ->children([
                IconPackField::make(
                    kind: 'ranks',
                    name: 'ranks',
                    id: self::FORM_ID . '-ranks-packs',
                    label: __('admin-server.fields.ranks.label'),
                    value: is_string($picked) && preg_match('/^[a-zA-Z0-9_\-]+$/', $picked) === 1
                        ? $picked
                        : (string) ( $server->ranks ?? 'default' ),
                    lang: 'admin-server.ranks_upload',
                    uploadUrl: (string) url('/admin/servers/upload-ranks'),
                    deleteUrl: (string) url('/admin/servers/delete-ranks'),
                    help: __('admin-server.fields.ranks.help'),
                    describe: self::describeRanks(...),
                ),
            ]);

        $premierPreview = Component::make('when', self::FORM_ID . '-ranks-premier')
            ->props(['field' => 'ranks_premier', 'value' => '1'])
            ->children([
                Component::make('raw')->props([
                    'html' => (string) view('admin-server::partials.ranks-premier-preview')->toHtml(),
                ]),
            ]);

        return [$premier, $packFields, $premierPreview];
    }

    /**
     * @return array{count: string, items: list<array<string, mixed>>}
     */
    private static function describeRanks(IconPack $icons): array
    {
        $pack = RankPack::of($icons);

        if ($pack->style() === 'numeric') {
            $items = array_map(static fn(array $tier): array => [
                'key' => $tier['from'] . '-' . $tier['to'],
                'title' => $tier['from'] === $tier['to'] ? (string) $tier['from'] : $tier['from'] . '–' . $tier['to'],
                'label' => (string) $tier['from'],
                'color' => $tier['color'],
            ], $pack->tiers());

            return ['count' => trans_choice('admin-server.ranks_upload.tiers', count($items)), 'items' => $items];
        }

        $items = array_map(
            static fn(array $rank): array => $rank
            + [
                'note' => $rank['min_points'] === null
                    ? null
                    : __('admin-server.ranks_upload.from_points', [
                        'points' => number_format($rank['min_points'], 0, '', ' '),
                    ]),
            ],
            $pack->all(),
        );

        return ['count' => trans_choice('admin-server.ranks_upload.count', count($items)), 'items' => $items];
    }

    /**
     * @return list<Component>
     */
    private static function scpslFields(?Server $server): array
    {
        $setting = static fn(string $key): string => (string) ( $server?->getSetting($key) ?? '' );

        return [
            Component::make('grid', self::FORM_ID . '-scpsl-acc')
                ->props(['columns' => 2])
                ->children([
                    Input::make('settings__scpsl_account_id', __('admin-server.fields.scpsl_account_id.label'))
                        ->type('text')
                        ->placeholder('1234567')
                        ->help(__('admin-server.fields.scpsl_account_id.help'))
                        ->value($setting('scpsl_account_id')),
                    Input::make('settings__scpsl_api_key', __('admin-server.fields.scpsl_api_key.label'))
                        ->type('password')
                        ->help(__('admin-server.fields.scpsl_api_key.help'))
                        ->placeholder($setting('scpsl_api_key') !== '' ? __('admin-server.add.rcon_keep') : ''),
                    ...self::clearBox('settings__scpsl_api_key', $setting('scpsl_api_key')),
                ]),
            Component::make('grid', self::FORM_ID . '-scpsl-tr')
                ->props(['columns' => 2])
                ->children([
                    Select::make('settings__scpsl_transport', __('admin-server.fields.scpsl_transport.label'))
                        ->options([
                            'sftp' => 'SFTP',
                            'ftp' => 'FTP',
                            'local' => __('admin-server.fields.scpsl_transport.local'),
                        ])
                        ->help(__('admin-server.fields.scpsl_transport.help'))
                        ->value($setting('scpsl_transport') !== '' ? $setting('scpsl_transport') : 'sftp'),
                    Input::make('settings__scpsl_ra_path', __('admin-server.fields.scpsl_ra_path.label'))
                        ->type('text')
                        ->help(__('admin-server.fields.scpsl_ra_path.help'))
                        ->value($setting('scpsl_ra_path')),
                ]),
            Component::make('grid', self::FORM_ID . '-scpsl-ftp')
                ->props(['columns' => 2])
                ->children([
                    Input::make('settings__scpsl_ftp_host', __('admin-server.fields.scpsl_ftp_host.label'))
                        ->type('text')
                        ->value($setting('scpsl_ftp_host')),
                    Input::make('settings__scpsl_ftp_port', __('admin-server.fields.scpsl_ftp_port.label'))
                        ->type('number')
                        ->placeholder('22')
                        ->value($setting('scpsl_ftp_port')),
                    Input::make('settings__scpsl_ftp_user', __('admin-server.fields.scpsl_ftp_user.label'))
                        ->type('text')
                        ->value($setting('scpsl_ftp_user')),
                    Input::make('settings__scpsl_ftp_pass', __('admin-server.fields.scpsl_ftp_pass.label'))
                        ->type('password')
                        ->placeholder($setting('scpsl_ftp_pass') !== '' ? __('admin-server.add.rcon_keep') : ''),
                    ...self::clearBox('settings__scpsl_ftp_pass', $setting('scpsl_ftp_pass')),
                ]),
        ];
    }

    /**
     * An empty secret field keeps the stored value, so removing it takes this box.
     *
     * @return list<CheckBox>
     */
    private static function clearBox(string $field, mixed $stored): array
    {
        return (
            is_string($stored) && $stored !== ''
                ? [CheckBox::make($field . SettingsPersister::CLEAR_SUFFIX, __('def.clear_stored_secret'))]
                : []
        );
    }
}
