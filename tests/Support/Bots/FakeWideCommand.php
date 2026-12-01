<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Bots;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Surfaces\Values\Field;

/** `/wide`: a form with more options than one Discord menu holds and a term with presets; keeps its last call. */
final class FakeWideCommand implements BotCommand
{
    public static ?BotRequest $last = null;

    public function name(): string
    {
        return 'wide';
    }

    public function description(): string
    {
        return 'wide';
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
        if ($request->button !== 'submit') {
            return BotReply::ask(
                'Wide',
                'submit',
                [
                    new Field('pick', 'Pick', Field::SELECT, true, null, self::labels(30)),
                    new Field('many', 'Many', Field::MULTI, true, [], self::labels(60)),
                    new Field('term', 'Term', Field::DURATION, true, 86400, [86400 => 'Day']),
                ],
                ['keep' => '1'],
            );
        }
        self::$last = $request;

        return BotReply::make('Done');
    }

    /** @return array<int, string> */
    private static function labels(int $count): array
    {
        $out = [];
        foreach (range(1, $count) as $id) {
            $out[$id] = 'Option ' . $id;
        }

        return $out;
    }
}
