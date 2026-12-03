<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Bots;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Modules\Payments\Contracts\WalletBalance;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

final class BalanceCommand implements BotCommand
{
    public function __construct(
        private readonly SurfaceRegistry $surfaces,
    ) {
    }

    public function name(): string
    {
        return 'balance';
    }

    public function description(): string
    {
        return 'bots.balance.description';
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

        $reply = BotReply::make(__('bots.balance.title'))->private();
        if (config('app.balance_enabled', true)) {
            $reply->fact(
                __('def.balance'),
                rtrim(rtrim(number_format(Minor::major(Minor::of((string) $user->balance)), 2, '.', ' '), '0'), '.')
                . ' '
                . (string) config('lk.currency_view', ''),
            );
        }
        foreach ($this->surfaces->providersAs(SurfaceKeys::WALLET_BALANCE, WalletBalance::class) as $wallet) {
            $line = $wallet->balance($user);
            if ($line !== null) {
                $reply->fact($line['label'], $line['value']);
            }
        }
        if ($reply->facts === []) {
            return $reply->line(__('bots.balance.none'));
        }

        return payments()->isTopUpAvailable()
            ? $reply->buttons(BotButton::link(__('bots.balance.top_up'), (string) url(route('lk'))))
            : $reply;
    }
}
