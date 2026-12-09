<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Surfaces;

use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Media;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\User;
use Flute\Core\Localization\LocaleText;

final class UserFormBuilder
{
    public const FORM_ID = 'user-edit-form';

    public static function mainForm(User $user, string $action): Form
    {
        $emailStatus = (string) view('admin-users::partials.email-status', ['user' => $user]);

        $fields = [
            Component::make('grid', self::FORM_ID . '-identity')
                ->props(['columns' => 2])
                ->children([
                    Input::make('name', __('admin-users.fields.name.label'))
                        ->type('text')
                        ->required()
                        ->placeholder(__('admin-users.fields.name.placeholder'))
                        ->value($user->name),
                    Input::make('login', __('admin-users.fields.login.label'))
                        ->type('text')
                        ->help(__('admin-users.fields.login.help'))
                        ->required()
                        ->placeholder(__('admin-users.fields.login.placeholder'))
                        ->value($user->login ?? ''),
                ]),
            Input::make('email', __('admin-users.fields.email.label'))
                ->type('email')
                ->placeholder(__('admin-users.fields.email.placeholder'))
                ->value($user->email ?? ''),
        ];

        if ($emailStatus !== '') {
            $fields[] = Component::make('raw', self::FORM_ID . '-email-status')->props(['html' => $emailStatus]);
        }

        // Balance is not a form field: it moves only through the ledger
        // (player page → Give / take balance), never as a raw number.
        $uri = Input::make('uri', __('admin-users.fields.uri.label'))
            ->type('text')
            ->help(__('admin-users.fields.uri.hint'))
            ->placeholder(__('admin-users.fields.uri.placeholder'))
            ->value($user->uri ?? '');
        $locale = self::localeField($user);
        $fields[] = $locale === null
            ? $uri
            : Component::make('grid', self::FORM_ID . '-profile')
                ->props(['columns' => 2])
                ->children([$uri, $locale]);

        $fields[] = Component::make('grid', self::FORM_ID . '-media')
            ->props(['columns' => 2])
            ->children([
                Media::make('avatar', __('admin-users.fields.avatar.label'))
                    ->aspect('1:1')
                    ->accept('image/png, image/jpeg, image/gif, image/webp')
                    ->value(self::uploaded($user->avatar, 'profile.default_avatar', 'assets/img/no_avatar.webp')),
                Media::make('banner', __('admin-users.fields.banner.label'))
                    ->accept('image/png, image/jpeg, image/gif, image/webp')
                    ->value(self::uploaded($user->banner, 'profile.default_banner', 'assets/img/no_banner.webp')),
            ]);

        $flags = [
            SwitchField::make('verified', __('admin-users.fields.verified.label'))
                ->help(__('admin-users.fields.verified.help'))
                ->value($user->verified),
            SwitchField::make('hidden', __('admin-users.fields.hidden.label'))
                ->help(__('admin-users.fields.hidden.help'))
                ->value($user->hidden),
        ];

        if (user()->can('admin.boss')) {
            $flags[] = SwitchField::make('approved', __('admin-users.fields.approved.label'))
                ->help(__('admin-users.fields.approved.help'))
                ->value($user->approved);
        }

        $fields[] = Component::make('grid', self::FORM_ID . '-flags')
            ->props(['columns' => 2])
            ->children($flags);

        $fields[] = Hidden::make('id')->value((string) $user->id);

        return Form::make(self::FORM_ID)
            ->action($action)
            ->method('post')
            ->fields($fields)
            ->rules([
                'name' => ['required', 'max:255'],
                'login' => ['required', 'max:255'],
                'email' => ['email'],
            ])
            ->bind(self::bound($user));
    }

    /** @return list<Component> */
    public static function securityTab(User $user): array
    {
        return UserAccountPanels::security($user, self::surfaceAction('resetPassword', $user));
    }

    /** @return list<Component> */
    public static function sessionsTab(User $user): array
    {
        return UserAccountPanels::sessions($user);
    }

    /** @return list<Component> */
    public static function socialsTab(User $user): array
    {
        return UserAccountPanels::socials($user, self::surfaceAction('addSocial', $user));
    }

    public static function surfaceAction(string $action, User $user): string
    {
        return (string) url(
            '/admin/ui/action?_surface=' . UserEditSurface::ID . '&_action=' . $action . '&id=' . $user->id,
        );
    }

    /** Only on a multilingual site; "" = the site default. */
    private static function localeField(User $user): ?Select
    {
        $locales = LocaleText::locales();
        if (count($locales) < 2) {
            return null;
        }

        $options = ['' => __('admin-users.fields.locale.site')];
        $meta = [];
        foreach ($locales as $locale) {
            $options[$locale] = __('langs.' . $locale);
            $flag = LocaleText::flag($locale);
            if ($flag !== null) {
                $meta[$locale] = ['image' => $flag];
            }
        }

        return Select::make('locale', __('admin-users.fields.locale.label'))
            ->options($options)
            ->optionsMeta($meta)
            ->help(__('admin-users.fields.locale.help'))
            ->value($user->locale ?? '');
    }

    /** @return array<string, mixed> */
    private static function bound(User $user): array
    {
        return [
            'name' => $user->name,
            'login' => $user->login ?? '',
            'email' => $user->email ?? '',
            'uri' => $user->uri ?? '',
            'locale' => $user->locale ?? '',
            'avatar' => self::uploaded($user->avatar, 'profile.default_avatar', 'assets/img/no_avatar.webp'),
            'banner' => self::uploaded($user->banner, 'profile.default_banner', 'assets/img/no_banner.webp'),
            'verified' => $user->verified,
            'hidden' => $user->hidden,
            'approved' => $user->approved,
            'id' => (string) $user->id,
        ];
    }

    /** The site's stock picture is not the player's upload: the field stays empty for it. */
    private static function uploaded(?string $path, string $configKey, string $default): string
    {
        $path = (string) $path;

        return $path === (string) config($configKey, $default) ? '' : $path;
    }
}
