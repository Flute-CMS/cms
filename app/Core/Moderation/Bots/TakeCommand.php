<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Bots;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\CompletesOptions;
use Flute\Core\Bots\Contracts\StaffCommand;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\ClaimTaken;
use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxClaims;
use Flute\Core\Players\Actor;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Surfaces\Values\Field;

/** Claims only a record the account sees in /staff; other messages press it as button `go` with `s` (queue key), `i` (record id). */
final class TakeCommand implements BotCommand, StaffCommand, CompletesOptions
{
    public const NAME = 'take';

    public const GO = 'go';

    /** @return array<string, string> queue key => its label */
    public static function sources(): array
    {
        $out = [];
        foreach (app(SurfaceRegistry::class)->providersAs(
            SurfaceKeys::MODERATION_INBOX,
            InboxSource::class,
        ) as $source) {
            $out[$source->key()] = $source->label();
        }

        return $out;
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'bots.take.description';
    }

    public function options(): array
    {
        return [
            // A text option completed per caller: a choice list is registered once per guild and would name every queue.
            new Field('queue', 'bots.take.queue', Field::TEXT, true, null, [], 64),
            new Field('item', 'bots.take.item', Field::TEXT, true, null, [], 32),
        ];
    }

    /** Only the queues the caller sees in /staff; what was typed narrows them, nothing matching shows them all. */
    public function complete(string $option, string $typed, BotRequest $request): array
    {
        if ($option !== 'queue' || $request->user === null) {
            return [];
        }

        $mine = [];
        foreach (app(Inbox::class)->sources(Actor::fromUser($request->user)) as $source) {
            $mine[$source->key()] = __($source->label());
        }
        $needle = mb_strtolower(trim($typed));
        $found = array_filter(
            $mine,
            static fn(string $label, int|string $key): bool => (
                $needle === ''
                || str_contains(mb_strtolower($label), $needle)
                || str_contains((string) $key, $needle)
            ),
            ARRAY_FILTER_USE_BOTH,
        );

        return array_slice($found !== [] ? $found : $mine, 0, 25, true);
    }

    public function permission(): ?string
    {
        return null;
    }

    public function needsAccount(): bool
    {
        return true;
    }

    public function availableTo(User $user): bool
    {
        return app(Inbox::class)->sources(Actor::fromUser($user)) !== [];
    }

    public function handle(BotRequest $request): BotReply
    {
        $pressed = $request->button === self::GO;
        $source = $request->arg($pressed ? 's' : 'queue');
        $id = $request->arg($pressed ? 'i' : 'item');
        $user = $request->user;
        $item =
            $user === null || $source === '' || $id === ''
                ? null
                : app(Inbox::class)->item($source, $id, Actor::fromUser($user));
        if ($item === null || $user === null) {
            return self::refusal(__('bots.take.not_found'));
        }
        $claims = app(InboxClaims::class);
        try {
            $claims->take($source, $id, $user->id);
        } catch (ClaimTaken $taken) {
            $holder = $claims->people([$taken->holderId])[$taken->holderId]['name'] ?? '';

            return self::refusal(__('bots.take.taken_by', ['name' => $holder]));
        }
        $staff = (string) url(route('staff.index'))->addParams(['source' => $source, 'item' => $id]);

        return BotReply::make(__('bots.take.done'), $item->title)
            ->tone(BotReply::TONE_GOOD)
            ->private()
            ->buttons(BotButton::link(__('bots.take.open'), $staff));
    }

    private static function refusal(string $text): BotReply
    {
        return BotReply::make('', $text)->tone(BotReply::TONE_BAD)->private();
    }
}
