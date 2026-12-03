<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Bots;

use Flute\Core\Bots\BotFields;
use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Surfaces\Values\Field;

/** `/tggrant`: asks servers as a checklist with a group and a term with presets, keeps what it was sent. */
final class FakeGrantCommand implements BotCommand
{
    /** @var ?array<string, mixed> */
    public static ?array $values = null;

    public static ?BotRequest $last = null;

    public function name(): string
    {
        return 'tggrant';
    }

    public function description(): string
    {
        return 'tggrant';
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
        $fields = self::fields();
        if ($request->button !== 'submit') {
            return BotReply::ask('Grant', 'submit', $fields);
        }
        self::$last = $request;
        self::$values = BotFields::check($fields, $request->args)[0];

        return BotReply::make('Done');
    }

    /** @return list<Field> */
    private static function fields(): array
    {
        return [
            new Field(
                'server',
                'Servers',
                Field::MULTI,
                true,
                [1, 2],
                [1 => 'A', 2 => 'B', 3 => 'C'],
                groups: [
                    'EU' => [1, 2],
                ],
            ),
            new Field('term', 'Term', Field::DURATION, true, 86400, [86400 => 'Day', 0 => 'Forever'], 30 * 86400),
        ];
    }
}
