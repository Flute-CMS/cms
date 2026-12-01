<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Bots;

use Flute\Core\Bots\BotFields;
use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\Featured;
use Flute\Core\Bots\Contracts\StaffCommand;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxDenied;
use Flute\Core\Moderation\InboxRefused;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;

/**
 * The staff queues in the site's bots: `/inbox` counts what waits for the caller, and the buttons under a
 * record pushed by {@see InboxBots} run its actions — through {@see Inbox::run()}, so the queue's permission,
 * the record and the action are checked again for the account linked to the messenger.
 */
final class InboxCommand implements BotCommand, StaffCommand, Featured
{
    public const NAME = 'inbox';

    /** Press of an action button; `go` = its confirmation, `form` = its answered fields. */
    public const ACT = 'act';

    private const GO = 'go';

    private const FORM = 'form';

    public function __construct(
        private readonly Inbox $inbox,
    ) {
    }

    public function rank(): int
    {
        return 10;
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'bots.inbox.description';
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
        return true;
    }

    public function availableTo(User $user): bool
    {
        return $this->inbox->sources(Actor::fromUser($user)) !== [];
    }

    public function handle(BotRequest $request): BotReply
    {
        // The press acts as the linked account: its full rights (the superuser's too), its name in the history.
        $previous = user()->getCurrentUser();
        if ($previous === null && $request->user !== null) {
            user()->setCurrentUser($request->user, false);
        }

        try {
            return $this->answer($request);
        } finally {
            if ($previous === null) {
                user()->clearCurrentUser();
            }
        }
    }

    private function answer(BotRequest $request): BotReply
    {
        $actor = Actor::fromUser($request->user);
        if ($request->button === null) {
            return $this->counts($actor);
        }

        $source = $request->arg('s');
        $item = $this->inbox->item($source, $request->arg('i'), $actor);
        $action = $item?->action($request->arg('a'));
        if ($item === null || $action === null || !$action->runs() || $action->elevated) {
            return BotReply::make('', __('bots.inbox.gone'))->tone(BotReply::TONE_WARN)->private()->replace();
        }

        $args = ['s' => $source, 'i' => $item->id, 'a' => $action->id];
        if ($action->fields !== [] && $request->button !== self::FORM) {
            return BotReply::ask(__($action->label), self::FORM, $action->fields, $args);
        }
        if ($action->confirm !== null && $action->fields === [] && $request->button !== self::GO) {
            return BotReply::make(__($action->label), __($action->confirm))
                ->buttons(BotButton::press(__($action->label), self::GO, $args, self::style($action)))
                ->private();
        }

        $errors = BotFields::check($action->fields, $request->args)[1];
        if ($errors !== []) {
            return BotReply::make(__($action->label), (string) reset($errors))
                ->tone(BotReply::TONE_BAD)
                ->private();
        }

        try {
            $outcome = $this->inbox->run(
                $source,
                $item->id,
                $action->id,
                $actor,
                new FluteRequest([], BotFields::input($action->fields, $request->args)),
            );
        } catch (InboxRefused $e) {
            return BotReply::make('', $e->getMessage())->tone(BotReply::TONE_BAD)->private();
        } catch (InboxDenied) {
            return BotReply::make('', __('bots.inbox.gone'))->tone(BotReply::TONE_WARN)->private();
        }

        return BotReply::make($item->title, is_string($outcome) ? $outcome : __('bots.inbox.done'))
            ->tone(BotReply::TONE_GOOD)
            ->replace();
    }

    /** What a record pushed to staff looks like: its facts, its picture, a button per action. */
    public static function card(string $source, InboxItem $item, string $queue): BotReply
    {
        $reply = BotReply::make($item->title, ...array_filter([$item->author, $item->object]))->footer($queue);
        foreach ($item->facts as $fact) {
            $reply->fact((string) $fact['label'], (string) $fact['value']);
        }
        foreach ($item->evidence as $evidence) {
            if ($evidence->kind === 'image' && $evidence->url !== null && $reply->image === null) {
                $reply->image(str_starts_with($evidence->url, '/') ? (string) url($evidence->url) : $evidence->url);
            }
        }

        $buttons = [];
        foreach ($item->actions as $action) {
            if ($action->runs() && !$action->elevated) {
                $buttons[] = BotButton::press(
                    __($action->label),
                    self::ACT,
                    ['s' => $source, 'i' => $item->id, 'a' => $action->id],
                    self::style($action),
                );
            }
        }
        $buttons[] = BotButton::link(
            __('bots.inbox.open'),
            url('staff')->get() . '?' . http_build_query(['view' => 'queue', 'source' => $source, 'item' => $item->id]),
        );

        return $reply->buttons(...$buttons)->tone($item->urgent ? BotReply::TONE_WARN : BotReply::TONE_NEUTRAL);
    }

    private function counts(Actor $actor): BotReply
    {
        $reply = BotReply::make(__('bots.inbox.title'))->private();
        $total = 0;
        $counts = $this->inbox->counts($actor);
        $empty = 0;
        foreach ($this->inbox->sources($actor) as $source) {
            $count = $counts[$source->key()] ?? 0;
            $total += $count;
            if ($count === 0) {
                $empty++;
            } else {
                $reply->fact(__($source->label()), (string) $count);
            }
        }
        if ($total > 0 && $empty > 0) {
            $reply->footer(__('bots.inbox.empty_rest', [':count' => $empty]));
        }

        return $total === 0
            ? $reply->line(__('bots.inbox.empty'))
            : $reply->buttons(BotButton::link(__('bots.inbox.open'), url('staff')->get()));
    }

    private static function style(QuickAction $action): string
    {
        return match ($action->variant) {
            'primary' => BotButton::SUCCESS,
            'danger' => BotButton::DANGER,
            default => BotButton::PLAIN,
        };
    }
}
