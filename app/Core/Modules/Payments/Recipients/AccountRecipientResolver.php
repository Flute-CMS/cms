<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Recipients;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Contracts\PaymentRecipientResolver;

/** Site account by login, numeric id or a link to its profile page. */
final class AccountRecipientResolver implements PaymentRecipientResolver
{
    public function key(): string
    {
        return 'account';
    }

    public function label(): string
    {
        return __('lk.recipient.account.label');
    }

    public function icon(): string
    {
        return 'sl.linear.user';
    }

    public function placeholder(): string
    {
        return __('lk.recipient.account.placeholder');
    }

    public function hint(): ?string
    {
        return __('lk.recipient.account.hint');
    }

    public function normalize(string $input): ?string
    {
        $input = trim($input);

        if (preg_match('~/profile/([A-Za-z0-9_.-]{1,64})/?(?:[?#].*)?$~', $input, $m)) {
            return ctype_digit($m[1]) ? 'id:' . (int) $m[1] : 'uri:' . $m[1];
        }

        if (ctype_digit($input) && strlen($input) <= 10) {
            return 'id:' . (int) $input;
        }

        if (preg_match('/^[\p{L}\p{N}_.-]{2,64}$/u', $input)) {
            return 'login:' . $input;
        }

        return null;
    }

    public function resolve(string $normalized): ?User
    {
        [$kind, $value] = explode(':', $normalized, 2) + [1 => ''];

        $user = match ($kind) {
            'id' => User::findByPK((int) $value),
            'uri' => User::findOne(['uri' => $value]),
            'login' => User::findOne(['login' => $value]),
            default => null,
        };

        return $user instanceof User ? $user : null;
    }
}
