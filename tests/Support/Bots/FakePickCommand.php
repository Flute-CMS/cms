<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Bots;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\CompletesOptions;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Surfaces\Values\Field;

/** `/tgpick`: a required player picked from matches, then a note; keeps the last call. */
final class FakePickCommand implements BotCommand, CompletesOptions
{
    public const PLAYERS = ['7' => 'Vasya', '8' => 'Vanya', '9' => 'Petya'];

    public static ?BotRequest $last = null;

    public function name(): string
    {
        return 'tgpick';
    }

    public function description(): string
    {
        return 'tgpick';
    }

    public function options(): array
    {
        return [
            new Field('player', 'Player', Field::TEXT, true, max: 64),
            new Field('note', 'Note', Field::TEXT, true, max: 20),
        ];
    }

    public function permission(): ?string
    {
        return null;
    }

    public function needsAccount(): bool
    {
        return false;
    }

    public function complete(string $option, string $typed, BotRequest $request): array
    {
        return (
            $option === 'player'
                ? array_filter(self::PLAYERS, static fn(string $name): bool => stripos($name, $typed) !== false)
                : []
        );
    }

    public function handle(BotRequest $request): BotReply
    {
        self::$last = $request;

        return BotReply::make('Picked ' . $request->arg('player'));
    }
}
