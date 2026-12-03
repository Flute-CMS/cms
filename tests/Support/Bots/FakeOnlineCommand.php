<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Bots;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;

/** A command with a button that redraws its own message, and a note of who called it. */
final class FakeOnlineCommand implements BotCommand
{
    /** @var array{0: string, 1: string, 2: bool} */
    public static array $seen = ['', '', false];

    public function name(): string
    {
        return 'online';
    }

    public function description(): string
    {
        return 'Who plays now';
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
        self::$seen = [$request->platform, $request->externalId, $request->public];

        return BotReply::make('Servers')
            ->replace($request->button === 'refresh')
            ->buttons(BotButton::press('Refresh', 'refresh'));
    }
}
