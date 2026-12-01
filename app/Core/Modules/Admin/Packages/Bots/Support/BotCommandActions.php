<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Bots\Support;

use Flute\Admin\Packages\Bots\Pages\BotCommandsPage;
use Flute\Admin\Packages\Bots\Surfaces\BotCommandEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Contracts\Featured;

final class BotCommandActions
{
    public static function toggle(PageContext $ctx): ActionResult
    {
        return self::with($ctx, static function (string $key, BotCommands $commands): ?ActionResult {
            if ($key === BotCommands::HELP) {
                return ActionResult::make()->toast(__('admin-bots.help_locked'), 'error');
            }
            $on = !$commands->enabled($key);
            BotCommandSettings::change($key, ['enabled' => $on ? null : false]);

            return self::done($on ? 'admin-bots.messages.enabled' : 'admin-bots.messages.disabled', $commands, $key);
        });
    }

    public static function platforms(PageContext $ctx): ActionResult
    {
        $chosen = (string) $ctx->input('platforms');

        return self::with($ctx, static function (string $key, BotCommands $commands) use ($chosen): ?ActionResult {
            $own = $commands->ownPlatforms($key);
            $picked = $chosen === 'both' ? $own : array_values(array_intersect($own, [$chosen]));
            if ($picked === [] || $key === BotCommands::HELP) {
                return null;
            }
            BotCommandSettings::change($key, ['platforms' => $picked === $own ? null : $picked]);

            return self::done('admin-bots.messages.platforms', $commands, $key);
        });
    }

    public static function greeting(PageContext $ctx): ActionResult
    {
        return self::with($ctx, static function (string $key, BotCommands $commands): ?ActionResult {
            $on = !$commands->featured($key);
            $own = ( $commands->all()[$key] ?? null ) instanceof Featured;
            BotCommandSettings::change($key, ['featured' => $on === $own ? null : $on]);

            return self::done(
                $on ? 'admin-bots.messages.greeting_on' : 'admin-bots.messages.greeting_off',
                $commands,
                $key,
            );
        });
    }

    public static function order(PageContext $ctx): ActionResult
    {
        $nodes = json_decode((string) $ctx->input('sortable', ''), true);
        $commands = app(BotCommands::class);
        $zones = BotCommandRows::greeting($commands);
        $moved = is_array($nodes)
            ? array_values(array_filter(array_map(static fn(mixed $node): string => is_array($node)
                && is_string($node['id'] ?? null)
                    ? $node['id']
                    : '', $nodes)))
            : [];
        $zone = $moved !== [] && in_array($moved[0], $zones['staff'], true) ? 'staff' : 'public';
        $moved = array_values(array_intersect($moved, $zones[$zone]));
        if ($moved === []) {
            return ActionResult::make()->toast(__('admin-bots.greeting.invalid'), 'error');
        }

        $zones[$zone] = array_merge($moved, array_values(array_diff($zones[$zone], $moved)));
        BotCommandSettings::greeting([...$zones['public'], ...$zones['staff']]);

        return ActionResult::make()->toast(__('admin-bots.greeting.saved'), 'success')->reload(BotCommandsPage::MENU);
    }

    public static function edit(PageContext $ctx): ActionResult
    {
        return self::with($ctx, static fn(string $key): ActionResult => ActionResult::make()->openSurface(BotCommandEditSurface::ID, [
            'type' => 'modal',
            'width' => 'md',
            'url' => (string) url('/admin/ui/surface?_surface=' . BotCommandEditSurface::ID . '&id=' . $key),
        ]));
    }

    public static function done(string $message, BotCommands $commands, string $key): ActionResult
    {
        return ActionResult::make()
            ->toast(__($message, [':name' => $commands->nameOf($key)]), 'success')
            ->reload(BotCommandsPage::TABLE)
            ->reload(BotCommandsPage::GREETING)
            ->reload(BotCommandsPage::MENU);
    }

    /** @param callable(string, BotCommands): ?ActionResult $change */
    private static function with(PageContext $ctx, callable $change): ActionResult
    {
        $commands = app(BotCommands::class);
        $key = (string) $ctx->input('id');
        if (!isset($commands->all()[$key])) {
            return ActionResult::make()->toast(__('admin-bots.messages.not_found'), 'error');
        }

        return $change($key, $commands) ?? ActionResult::make()->reload(BotCommandsPage::TABLE);
    }
}
