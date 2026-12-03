<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Bots;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\CompletesOptions;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Surfaces\Values\Field;

/** A command with options, completion and a form; keeps every request it was run with. */
final class FakePunishCommand implements BotCommand, CompletesOptions
{
    /** @var list<BotRequest> */
    public static array $calls = [];

    public function __construct(
        private readonly string $name = 'punish',
        private readonly bool $needsAccount = false,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return '';
    }

    public function options(): array
    {
        return [
            new Field('Player', 'Player'),
            new Field('reason', 'Reason', Field::SELECT, true, null, ['cheat' => 'Cheats'], null, 'Why'),
            new Field('days', 'Days', Field::NUMBER, false, null, [], 30),
            new Field('silent', 'Silent', Field::TOGGLE),
        ];
    }

    public function permission(): ?string
    {
        return null;
    }

    public function needsAccount(): bool
    {
        return $this->needsAccount;
    }

    public function handle(BotRequest $request): BotReply
    {
        self::$calls[] = $request;

        return (
            $request->button === 'apply'
                ? BotReply::make('Done')->replace()
                : BotReply::ask(
                    'Punish',
                    'apply',
                    [
                        new Field('note', 'Note', Field::TEXTAREA),
                        new Field('term', 'Term', Field::SEGMENT, true, '1d', ['1d' => 'Day', '7d' => 'Week']),
                    ],
                    ['player' => $request->arg('Player')],
                )
        );
    }

    public function complete(string $option, string $typed, BotRequest $request): array
    {
        return $option === 'Player' ? ['7' => "Ann ({$typed}, {$request->arg('days')})", '8' => 'Bob', '9' => ''] : [];
    }
}
