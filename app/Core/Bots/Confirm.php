<?php

declare(strict_types = 1);

namespace Flute\Core\Bots;

use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;

/** A one-time cache key only its asker may spend; buttons `confirm` (argument `k`) and `cancel`. */
final class Confirm
{
    public const YES = 'confirm';

    public const NO = 'cancel';

    public const SECONDS = 60;

    /** @param array<string, mixed> $what */
    public static function ask(BotRequest $request, string $title, string $text, array $what): BotReply
    {
        $key = bin2hex(random_bytes(8));
        cache()->set(self::key($key), ['caller' => self::caller($request), 'what' => $what], self::SECONDS);

        return BotReply::make($title, $text)
            ->footer(__('bots.confirm.hint', ['seconds' => self::SECONDS]))
            ->tone(BotReply::TONE_WARN)
            ->private()
            ->buttons(
                BotButton::press(__('bots.confirm.yes'), self::YES, ['k' => $key], BotButton::DANGER),
                BotButton::press(__('bots.confirm.no'), self::NO),
            );
    }

    /** @return ?array<string, mixed> null = expired, spent or someone else's */
    public static function take(BotRequest $request): ?array
    {
        $key = $request->arg('k');
        if (preg_match('/\A[0-9a-f]{16}\z/', $key) !== 1) {
            return null;
        }
        $stored = cache()->get(self::key($key));
        if (!is_array($stored) || ( $stored['caller'] ?? null ) !== self::caller($request)) {
            return null;
        }
        cache()->delete(self::key($key));

        return is_array($stored['what'] ?? null) ? $stored['what'] : null;
    }

    public static function cancelled(): BotReply
    {
        return BotReply::make('', __('bots.confirm.cancelled'))->private()->replace();
    }

    public static function expired(): BotReply
    {
        return BotReply::make('', __('bots.confirm.expired'))->tone(BotReply::TONE_BAD)->private()->replace();
    }

    public static function key(string $key): string
    {
        return 'bots.confirm.' . $key;
    }

    private static function caller(BotRequest $request): string
    {
        return $request->platform . ':' . $request->externalId;
    }
}
