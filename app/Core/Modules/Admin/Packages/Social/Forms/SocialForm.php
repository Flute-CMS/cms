<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Forms;

use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Icon;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\SocialNetwork;

/** Stateless builder for the social network create/edit {@see Form}. */
final class SocialForm
{
    public static function build(?SocialNetwork $social, SocialDriverCatalog $catalog): Form
    {
        $isEdit = $social !== null;
        $action = $isEdit ? 'updateSocial' : 'saveSocial';
        $surfaceUrl = '/admin/ui/action?_surface=social.form&_action=' . $action;

        $form = Form::make('social-form');
        $form->action($surfaceUrl);

        foreach (self::fields($social, $catalog) as $node) {
            $form->child($node);
        }

        $form->bind(self::values($social));

        return $form;
    }

    /**
     * @return list<Component>
     */
    private static function fields(?SocialNetwork $social, SocialDriverCatalog $catalog): array
    {
        $isEdit = $social !== null;
        $currentKey = $social?->key;

        $registeredKeys = [];
        foreach (SocialNetwork::findAll() as $existing) {
            $registeredKeys[] = $existing->key;
        }

        $settings = $isEdit ? $social->getSettings() : [];
        $masked = static fn(mixed $stored, string $empty = ''): string => is_scalar($stored) && (string) $stored !== ''
            ? '••••••••'
            : $empty;

        $fields = [];

        if ($isEdit) {
            $fields[] = Hidden::make('id')->value((string) $social->id);
            // Driver key is immutable after creation; kept hidden so applyReactive still drives the `when` groups.
            $fields[] = Hidden::make('driverKey')->value((string) $currentKey);
        } else {
            $available = $catalog->availableDrivers($registeredKeys, $currentKey);
            $fields[] = Select::make('driverKey', __('admin-social.fields.driver.label'))
                ->required()
                ->options(self::driverOptions($available))
                // Same logos as the provider cards, in the list and the chosen value.
                ->optionsMeta(array_map(
                    static fn(string $key): array => ['icon' => $catalog->iconFor($key)],
                    array_combine(array_keys($available), array_map('strval', array_keys($available))),
                ));
        }

        // Rarely touched: folded under "More options" so the form opens on the keys.
        $advanced = [];
        $advanced[] = Icon::make('icon', __('admin-social.fields.icon.label'))
            ->package('si')
            ->required()
            ->value($isEdit ? (string) $social->icon : $catalog->iconFor((string) $currentKey));

        $fields[] = SwitchField::make('allow_to_register', __('admin-social.fields.allow_register.label'))
            ->help(__('admin-social.fields.allow_register.help'))
            ->value($social->allowToRegister ?? true ? '1' : '0');

        $cooldown = (int) ( $social->cooldownTime ?? 0 );
        $cooldowns = [];
        foreach ([0 => 'none', 3600 => 'h1', 86400 => 'd1', 604800 => 'd7', 2592000 => 'd30'] as $seconds => $key) {
            $cooldowns[$seconds] = __('admin-social.fields.cooldown_time.options.' . $key);
        }
        // A stored value outside the ready-made ones stays selectable.
        $cooldowns[$cooldown] ??= __('admin-social.fields.cooldown_time.options.seconds', [':n' => $cooldown]);

        $advanced[] = Select::make('cooldown_time', __('admin-social.fields.cooldown_time.label'))
            ->options($cooldowns)
            ->required()
            ->help(__('admin-social.fields.cooldown_time.popover'))
            ->value((string) $cooldown);

        $advanced[] = Input::make('settings__proxy', __('admin-social.fields.proxy.label'))
            ->type('text')
            ->placeholder(__('admin-social.fields.proxy.placeholder'))
            ->help(__('admin-social.fields.proxy.small'))
            ->value((string) ( $settings['proxy'] ?? '' ));

        $credentialDrivers = self::credentialDriverKeys($catalog);
        $fields[] = Component::make('when', 'social-credentials')
            ->props(['field' => 'driverKey', 'value' => implode(',', $credentialDrivers)])
            ->children([
                Input::make('settings__id', __('admin-social.labels.client_id'))
                    ->type('text')
                    ->value((string) ( $settings['id'] ?? '' )),
                Input::make('settings__secret', __('admin-social.labels.client_secret'))
                    ->type('password')
                    ->placeholder($masked($settings['secret'] ?? null))
                    ->value(''),
            ]);

        $advanced[] = Component::make('when', 'social-credentials-more')
            ->props(['field' => 'driverKey', 'value' => implode(',', $credentialDrivers)])
            ->children([
                Input::make('settings__scope', __('admin-social.labels.scope'))
                    ->type('text')
                    ->help(__('admin-social.labels.scope_help'))
                    ->value((string) ( $settings['scope'] ?? '' )),
                Textarea::make('settings__service_token', __('admin-social.labels.service_token'))
                    ->rows(2)
                    ->ai(false)
                    ->help(__('admin-social.labels.service_token_help'))
                    ->placeholder($masked($settings['service_token'] ?? null))
                    ->value(''),
            ]);

        // The Steam key lives with the Steam sign-in method, not in the general settings.
        $fields[] = Component::make('when', 'social-steam')
            ->props(['field' => 'driverKey', 'value' => 'Steam,HttpsSteam'])
            ->children([
                Input::make('steam_api', __('admin-social.setup.steam_key'))
                    ->placeholder($masked(config('app.steam_api', ''), 'XXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX'))
                    ->help(__('admin-social.setup.steam_key_help'))
                    ->value(''),
            ]);

        // Apple: Client ID is the Services ID, the secret is the .p8 key; the site signs the client secret.
        $fields[] = Component::make('when', 'social-apple')
            ->props(['field' => 'driverKey', 'value' => 'Apple'])
            ->children([
                Input::make('settings__team_id', __('admin-social.setup.apple.team_id'))
                    ->type('text')
                    ->placeholder('ABCDE12345')
                    ->value((string) ( $settings['team_id'] ?? '' )),
                Input::make('settings__key_id', __('admin-social.setup.apple.key_id'))
                    ->type('text')
                    ->placeholder('XYZ987ABCD')
                    ->help(__('admin-social.setup.apple.form_help'))
                    ->value((string) ( $settings['key_id'] ?? '' )),
            ]);

        $fields[] = Component::make('when', 'social-discord')
            ->props(['field' => 'driverKey', 'value' => 'Discord'])
            ->children([
                Input::make('settings__token', __('admin-social.edit.discord_token'))
                    ->type('password')
                    ->placeholder($masked(
                        $settings['token'] ?? null,
                        __('admin-social.edit.discord_token_placeholder'),
                    ))
                    ->help(__('admin-social.edit.discord_token_help', ['url' => url('/admin/discord')]))
                    ->value(''),
                Input::make('settings__guild_id', __('admin-social.edit.discord_guild_id'))
                    ->type('text')
                    ->placeholder(__('admin-social.edit.discord_guild_id_placeholder'))
                    ->help(__('admin-social.edit.discord_guild_id_help'))
                    ->value((string) ( $settings['guild_id'] ?? '' )),
            ]);

        $fields[] = Component::make('disclosure', 'social-form-more')->children($advanced);

        $fields[] = Component::make('button', 'social-form-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => $isEdit ? 'def.save' : 'admin-social.buttons.add',
        ]);

        return $fields;
    }

    /**
     * All driver keys except Steam, which needs no OAuth credentials.
     *
     * @return list<string>
     */
    private static function credentialDriverKeys(SocialDriverCatalog $catalog): array
    {
        $keys = array_keys($catalog->allDrivers());
        $keys = array_values(array_filter($keys, static fn(string $k): bool => $k !== 'Steam'));

        return $keys;
    }

    /**
     * @param array<string, string> $available
     * @return array<string, string>
     */
    private static function driverOptions(array $available): array
    {
        $options = ['' => __('admin-social.fields.driver.placeholder')];
        foreach ($available as $key => $label) {
            $options[(string) $key] = (string) $label;
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(?SocialNetwork $social): array
    {
        if ($social === null) {
            return [
                'allow_to_register' => '1',
                'cooldown_time' => 0,
            ];
        }

        $settings = $social->getSettings();

        return [
            'id' => $social->id,
            'driverKey' => $social->key,
            'icon' => $social->icon,
            'allow_to_register' => $social->allowToRegister ? '1' : '0',
            'cooldown_time' => $social->cooldownTime,
            'settings__proxy' => $settings['proxy'] ?? '',
            'settings__id' => $settings['id'] ?? '',
            'settings__scope' => $settings['scope'] ?? '',
            'settings__guild_id' => $settings['guild_id'] ?? '',
            'settings__team_id' => $settings['team_id'] ?? '',
            'settings__key_id' => $settings['key_id'] ?? '',
        ];
    }
}
