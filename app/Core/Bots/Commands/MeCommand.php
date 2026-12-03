<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Commands;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\Featured;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;

/** The caller's own site account: name, roles, balance, when they joined. */
final class MeCommand implements BotCommand, Featured
{
    public function rank(): int
    {
        return 40;
    }

    public function name(): string
    {
        return 'me';
    }

    public function description(): string
    {
        return 'bots.me.description';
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

    public function handle(BotRequest $request): BotReply
    {
        $user = $request->user;
        if ($user === null) {
            return BotReply::make('', __('bots.errors.not_linked'))->private();
        }

        $roles = [];
        foreach ($user->roles as $role) {
            $roles[] = (string) $role->name;
        }

        $reply = BotReply::make((string) $user->name)
            ->image($user->getAvatarUrl())
            ->private();

        if ($roles !== []) {
            $reply->fact(__('bots.me.roles'), implode(', ', $roles));
        }
        if (config('app.balance_enabled', true)) {
            $reply->fact(
                __('bots.me.balance'),
                rtrim(rtrim(number_format((float) $user->balance, 2, '.', ' '), '0'), '.')
                . ' '
                . (string) config('lk.currency_view', ''),
            );
        }
        $reply->fact(__('bots.me.joined'), $user->createdAt->format('d.m.Y'), $user->createdAt);

        return $reply->buttons(BotButton::link(
            __('bots.me.open'),
            (string) url(route('profile.show', ['id' => $user->getUrl()])),
        ));
    }
}
