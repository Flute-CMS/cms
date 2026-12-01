<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Commands;

use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\HelpSection;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;

final class HelpCommand implements BotCommand
{
    public function name(): string
    {
        return 'help';
    }

    public function description(): string
    {
        return 'bots.help.description';
    }

    public function options(): array
    {
        return [];
    }

    public function permission(): ?string
    {
        return null;
    }

    public function needsAccount(): bool
    {
        return false;
    }

    public function handle(BotRequest $request): BotReply
    {
        $commands = app(BotCommands::class);
        $offered = $commands->offered($request->user, $request->platform);
        unset($offered['public'][$this->name()]);

        $groups = [];
        foreach ($offered['public'] as $name => $command) {
            $groups[$command instanceof HelpSection ? $command->section() : 'bots.help.everyone'][$name] = $command;
        }
        if ($offered['staff'] !== []) {
            $groups['bots.help.staff'] = $offered['staff'];
        }

        $reply = BotReply::make(__('bots.help.title', [':site' => (string) config('app.name', '')]))->private();
        foreach ($groups as $title => $group) {
            if (count($groups) > 1) {
                $reply->section(__($title));
            }
            foreach ($group as $name => $command) {
                $reply->fact(self::usage($commands->nameOf($name), $command), $commands->describe($name));
            }
        }

        if ($request->user === null) {
            $reply
                ->line(__('bots.help.not_linked'))
                ->buttons(BotButton::link(__('bots.link_account'), (string) url('/profile/settings?tab=social')));
        }

        return self::shortcuts($reply, $request)->buttons(BotButton::link(__('bots.open_site'), (string) url('/')));
    }

    public static function welcome(BotRequest $request, string $title, string ...$text): BotReply
    {
        return self::shortcuts(BotReply::make($title, ...$text), $request)
            ->buttons(BotButton::command(__('bots.help.button'), 'help'));
    }

    private static function shortcuts(BotReply $reply, BotRequest $request): BotReply
    {
        foreach (array_chunk(app(BotCommands::class)->shortcuts($request->user, $request->platform), 2) as $row) {
            $reply->buttons(...$row);
        }

        return $reply;
    }

    private static function usage(string $name, BotCommand $command): string
    {
        $first = $command->options()[0] ?? null;

        return (
            '/' . $name . ( $first !== null && !$first->required ? ' [' . mb_strtolower(__($first->label)) . ']' : '' )
        );
    }
}
