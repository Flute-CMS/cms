<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Discord\Pages;

use Closure;
use Flute\Admin\Packages\Discord\Handlers\CheckDiscordBotAction;
use Flute\Admin\Packages\Discord\Handlers\ConnectDiscordAppAction;
use Flute\Admin\Packages\Discord\Handlers\EnableDiscordCommandsAction;
use Flute\Admin\Packages\Discord\Handlers\SaveDiscordBotAction;
use Flute\Admin\Packages\Discord\Handlers\SaveDiscordServerAction;
use Flute\Admin\Packages\Discord\Handlers\SendDiscordTestAction;
use Flute\Admin\Packages\Discord\Handlers\SyncDiscordCommandsAction;
use Flute\Admin\Packages\Discord\Support\DiscordState;
use Flute\Admin\Packages\Discord\Support\DiscordSteps;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Resilience\ProxyUrl;

/**
 * "Connect the Discord bot" wizard (/admin/discord?step=...). The token and client secret are never rendered back.
 */
final class DiscordSetupPage extends Page
{
    public const URL = DiscordState::URL;

    private const T = 'admin-discord.';

    private const PERMISSION = 'admin.socials';

    public function title(): ?string
    {
        return self::T . 'title';
    }

    public function permission(): string|array|null
    {
        return self::PERMISSION;
    }

    public function schema(PageContext $ctx): Schema
    {
        $step = DiscordState::step((string) $ctx->input('step', ''));
        $reached = array_search(DiscordState::reached(), DiscordState::STEPS, true);

        $steps = [];
        foreach (DiscordState::STEPS as $i => $key) {
            $steps[] = [
                'key' => $key,
                'label' => self::T . 'steps.' . $key,
                'href' => $key !== 'done' && $i <= $reached ? DiscordState::stepUrl($key) : null,
            ];
        }

        $body = match ($step) {
            'app' => DiscordSteps::app(),
            'bot' => DiscordSteps::bot(),
            'server' => DiscordSteps::server(),
            'commands' => DiscordSteps::commands(),
            default => DiscordSteps::done(),
        };
        $heading = $step === 'done'
            ? []
            : [Component::make('wizard-heading')->props([
                'title' => self::T . $step . '.title',
                'lead' => self::T . $step . '.lead',
            ])];
        // Came here to add the sign-in button: say why this is the bot's setup and keep the way back.
        if ($step === 'app' && $ctx->input('from') === 'socials') {
            array_unshift(
                $heading,
                Component::make('alert', 'discord-from-socials')
                    ->props(['variant' => 'info', 'text' => self::T . 'from_socials'])
                    ->child(Component::make('button', 'discord-back-socials')->props([
                        'label' => self::T . 'back_to_socials',
                        'variant' => 'secondary',
                        'href' => (string) url('/admin/socials'),
                    ])),
            );
        }

        return Schema::make([
            Component::make('wizard', 'discord-setup')
                ->props([
                    'title' => self::T . 'title',
                    'docs' => 'integrations/bots#discord',
                    'tabs' => HubTabs::bots($ctx)?->getProp('tabs') ?? [],
                    'exitUrl' => (string) url('/admin/main-settings#notifications'),
                    'current' => $step,
                    'steps' => $steps,
                ])
                ->children(array_merge($heading, $body)),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        // A pasted secret or token is a credential; picking a server is not.
        $pasted = static fn(string $field): Closure => static fn(PageContext $c): bool => (
            trim((string) $c->input($field, '')) !== ''
        );
        $on = static fn(string $name): ActionDescriptor => ActionDescriptor::make($name)->authorize(self::PERMISSION);

        return (new ActionRegistry())
            ->register(
                $on('connectApp')->requiresElevation($pasted('client_secret'))->handler(ConnectDiscordAppAction::class),
            )
            ->register(
                $on('saveBot')
                    ->requiresElevation(
                        static fn(PageContext $c): bool => (
                            $pasted('token')($c)
                            || trim((string) $c->input('proxy', '')) !== ProxyUrl::withoutPassword(
                                DiscordSteps::storedProxy(),
                            )
                        ),
                    )
                    ->handler(SaveDiscordBotAction::class),
            )
            ->register($on('saveServer')->handler(SaveDiscordServerAction::class))
            ->register($on('enableCommands')->handler(EnableDiscordCommandsAction::class))
            ->register($on('check')->handler(CheckDiscordBotAction::class))
            ->register($on('syncCommands')->handler(SyncDiscordCommandsAction::class))
            ->register($on('sendTest')->handler(SendDiscordTestAction::class));
    }
}
