<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord;

use Flute\Admin\Packages\Discord\Support\DiscordRoles;
use Flute\Admin\Packages\Search\Services\AdminActionsRegistry;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Support\PickerSources;

final class DiscordPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');
        $this->loadViews('Resources/views', 'admin-discord');
        $this->loadTranslations('Resources/lang');

        PickerSources::register('discord-roles', DiscordRoles::options(...));

        AdminActionsRegistry::register(
            'discord-bot',
            __('admin-discord.search.title'),
            'si.brands.discord',
            '',
            __('admin-discord.search.keywords'),
            '/admin/discord',
            'admin.socials',
        );
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.socials'];
    }

    public function getPriority(): int
    {
        return 42;
    }
}
