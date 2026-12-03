<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Bots;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Surfaces\Values\Field;

/** `/tgform`: asks a choice, a short text and a conditional text, and keeps the last call it got. */
final class FakeFormCommand implements BotCommand
{
    public static ?BotRequest $last = null;

    public function name(): string
    {
        return 'tgform';
    }

    public function description(): string
    {
        return 'tgform';
    }

    public function options(): array
    {
        return [new Field('kind', 'Kind')];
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
        self::$last = $request;
        if ($request->button === 'submit' || $request->args !== []) {
            return BotReply::make('Done');
        }

        return BotReply::ask(
            'Report',
            'submit',
            [
                new Field('kind', 'Kind', Field::SELECT, true, null, ['a' => 'Alpha', 'b' => 'Beta']),
                new Field('note', 'Note', Field::TEXT, true, max: 20),
                new Field('extra', 'Extra', Field::TEXT, showIf: ['kind' => 'a']),
            ],
            ['keep' => '1'],
        );
    }
}
