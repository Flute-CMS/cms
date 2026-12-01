<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Recipients;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Contracts\PaymentRecipientResolver;
use Flute\Core\Modules\Payments\Exceptions\PaymentRecipientException;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * Who a top-up is for: resolves "type + raw input" to the site account that gets credited.
 * Failures read the same to the caller, so the form cannot reveal more than a masked name.
 */
final class PaymentRecipients
{
    private const MAX_INPUT = 200;

    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /** @return array<string, PaymentRecipientResolver> keyed by resolver key, in registry order */
    public function resolvers(): array
    {
        $out = [];
        foreach ($this->registry->providersAs(SurfaceKeys::PAYMENT_RECIPIENT, PaymentRecipientResolver::class) as $r) {
            $out[$r->key()] ??= $r;
        }

        return $out;
    }

    public function guestEnabled(): bool
    {
        return (bool) config('lk.guest_topup', false) && $this->resolvers() !== [];
    }

    /** @return list<array{key: string, label: string, icon: string, placeholder: string, hint: ?string}> */
    public function forView(): array
    {
        $out = [];
        foreach ($this->resolvers() as $resolver) {
            $out[] = [
                'key' => $resolver->key(),
                'label' => $resolver->label(),
                'icon' => $resolver->icon(),
                'placeholder' => $resolver->placeholder(),
                'hint' => $resolver->hint(),
            ];
        }

        return $out;
    }

    /**
     * @throws PaymentRecipientException
     * @return array{user: User, source: string}
     */
    public function resolve(string $type, string $input): array
    {
        $resolver = $this->resolvers()[$type] ?? null;
        if ($resolver === null) {
            throw new PaymentRecipientException(__('lk.recipient.unknown_type'));
        }

        $input = trim($input);
        if ($input === '') {
            throw new PaymentRecipientException(__('lk.recipient.required'));
        }

        $normalized = mb_strlen($input) > self::MAX_INPUT ? null : $resolver->normalize($input);
        if ($normalized === null) {
            throw new PaymentRecipientException(__('lk.recipient.invalid_format'));
        }

        $user = $resolver->resolve($normalized);
        if (!$user instanceof User || $user->isTemporary) {
            throw new PaymentRecipientException(__('lk.recipient.not_found'));
        }

        return ['user' => $user, 'source' => $type . ':' . $normalized];
    }

    /**
     * Credited account and payer for a new invoice. A named recipient wins;
     * otherwise the payer tops up their own balance. Guests must name one.
     *
     * @throws PaymentRecipientException
     * @return array{0: User, 1: ?User} [recipient, payer]
     */
    public static function parties(?User $recipient, ?User $current): array
    {
        $credited = $recipient ?? $current;
        if ($credited === null) {
            throw new PaymentRecipientException(__('lk.recipient.required'));
        }

        return [$credited, $current];
    }

    /** @return array{name: string, avatar: string} */
    public static function preview(User $user): array
    {
        return ['name' => self::mask($user->name), 'avatar' => $user->getAvatarUrl()];
    }

    public static function mask(string $name): string
    {
        $chars = mb_str_split(trim($name));
        $count = count($chars);

        if ($count === 0) {
            return '•••';
        }

        if ($count <= 3) {
            return $chars[0] . '•••';
        }

        return $chars[0] . $chars[1] . str_repeat('•', min(4, $count - 3)) . $chars[$count - 1];
    }
}
