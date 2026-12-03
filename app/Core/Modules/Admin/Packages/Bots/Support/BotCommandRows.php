<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Bots\Support;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\ModulesManager\ModuleManager;
use Throwable;

final class BotCommandRows
{
    public const CORE = 'core';

    /**
     * @return list<array{id: string, group: string, name: string, description: string, staff: bool, enabled: bool,
     *     locked: bool, platforms: list<string>, own: list<string>, featured: bool}>
     */
    public static function rows(BotCommands $commands): array
    {
        $rows = [];
        foreach ($commands->all() as $key => $command) {
            $rows[] = [
                'id' => $key,
                'group' => self::ownerOf($command),
                'name' => $commands->nameOf($key),
                'description' => $commands->describe($key),
                'staff' => self::staff($command),
                'enabled' => $commands->enabled($key),
                'locked' => $key === BotCommands::HELP,
                'platforms' => $commands->platformsOf($key),
                'own' => $commands->ownPlatforms($key),
                'featured' => $commands->featured($key),
            ];
        }
        usort(
            $rows,
            static fn(array $a, array $b): int => ( $a['group'] !== self::CORE ) <=> ( $b['group'] !== self::CORE ),
        );

        return $rows;
    }

    /**
     * @param list<array{group: string}> $rows
     * @return list<array{key: string, label: string}>
     */
    public static function groups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row['group']] ??= ['key' => $row['group'], 'label' => self::label($row['group'])];
        }

        return array_values($groups);
    }

    /**
     * @return array{public: list<string>, staff: list<string>}
     */
    public static function greeting(BotCommands $commands): array
    {
        $all = $commands->all();
        $keys = array_keys(array_filter(
            $all,
            static fn(string $key): bool => $commands->enabled($key) && $commands->featured($key),
            ARRAY_FILTER_USE_KEY,
        ));
        $position = array_flip($keys);
        usort(
            $keys,
            static fn(string $a, string $b): int => (
                [$commands->placeOf($a), $position[$a]] <=> [
                    $commands->placeOf($b),
                    $position[$b],
                ]
            ),
        );

        $out = ['public' => [], 'staff' => []];
        foreach ($keys as $key) {
            $out[self::staff($all[$key]) ? 'staff' : 'public'][] = $key;
        }

        return $out;
    }

    private static function staff(BotCommand $command): bool
    {
        try {
            return BotCommands::forStaff($command);
        } catch (Throwable) {
            return false;
        }
    }

    private static function ownerOf(BotCommand $command): string
    {
        $owner = SettingsPlacement::ownerOf($command);

        return $owner !== '' ? $owner : self::CORE;
    }

    private static function label(string $group): string
    {
        if ($group === self::CORE) {
            return __('admin-bots.core');
        }

        try {
            return app(ModuleManager::class)->getModule($group)->title();
        } catch (Throwable) {
            return $group;
        }
    }
}
