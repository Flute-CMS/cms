<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Studio\Shell\ShellBlock;

/** default = the user's wallet chip, guest = the guest top-up button. */
final class ShellBalance extends ShellBlock
{
    protected static function name(): string
    {
        return 'balance';
    }

    protected static function icon(): string
    {
        return 'sl.linear.wallet';
    }

    protected static function region(): string
    {
        return 'end';
    }

    public static function variants(): array
    {
        return ['default', 'guest'];
    }

    public static function shown(array $settings, string $variant): bool
    {
        if (!payments()->isTopUpAvailable()) {
            return false;
        }

        return $variant === 'guest'
            ? !user()->isLoggedIn() && app(PaymentRecipients::class)->guestEnabled()
            : user()->isLoggedIn();
    }

    /** Top-up links are full page loads: not boosted. */
    public static function boost(): bool
    {
        return false;
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(optional: ['data-modal-open', 'data-tooltip']);
    }

    public static function model(array $settings, array $data): array
    {
        $u = user()->getCurrentUser();
        $balance = (float) ( $u->balance ?? 0 );
        $currency = (string) config('lk.currency_view');

        return [
            'topup_modal' => config('lk.only_modal') ? '1' : '',
            'topup_url' => (string) url('/lk'),
            'topup_label' => __('def.top_up'),
            'amount' => number_format($balance, 0, '.', ' ') . "\u{00A0}" . $currency,
            'aria' => __('def.top_up') . ': ' . __('def.balance') . ' ' . number_format($balance, 2) . ' ' . $currency,
        ];
    }
}
