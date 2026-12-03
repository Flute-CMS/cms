<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Studio\Shell\ShellBlock;

/** Avatar + account menu for a user, sign-in buttons for a guest. */
final class ShellProfile extends ShellBlock
{
    protected static function name(): string
    {
        return 'profile';
    }

    protected static function icon(): string
    {
        return 'sl.linear.user-circle';
    }

    protected static function region(): string
    {
        return 'end';
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(hooks: ['data-profile-toggle'], optional: [
            'data-profile-avatar',
            'data-avatar-user',
            'data-modal-open',
            'data-auth-tab',
        ]);
    }

    public static function model(array $settings, array $data): array
    {
        $u = user()->getCurrentUser();

        if ($u === null) {
            return [
                'guest' => '1',
                'auth_enabled' => config('app.auth_enabled', true) ? '1' : '',
                // social-only sign-in keeps its buttons in the Blade view
                'password' => !config('auth.only_social', false) || social()->isEmpty() ? '1' : '',
                'modal' => config('auth.only_modal') ? '1' : '',
                'can_register' => config('app.maintenance_mode') ? '' : '1',
                'login_url' => (string) url('login'),
                'register_url' => (string) url('register'),
                'login_label' => __('def.login'),
                'register_label' => __('def.register'),
            ];
        }

        return [
            'guest' => '',
            'name' => (string) $u->name,
            'user_id' => (string) $u->id,
            'avatar' => (string) $u->getAvatarUrl(),
            'online_class' => $u->isOnline() ? 'is-online' : '',
            'label' => __('def.profile') . ' ' . $u->name,
        ];
    }

    public static function parts(array $settings, array $data, array $children): array
    {
        return [
            'menu' => user()->isLoggedIn() ? (string) view('flute::components.header.profile-menu')->render() : '',
        ];
    }
}
