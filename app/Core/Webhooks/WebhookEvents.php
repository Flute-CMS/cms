<?php

declare(strict_types = 1);

namespace Flute\Core\Webhooks;

use InvalidArgumentException;

/**
 * Events a webhook subscription can name; '*' receives every one. Modules declare theirs with self::register().
 */
final class WebhookEvents
{
    public const USER_REGISTERED = 'user.registered';

    public const USER_UPDATED = 'user.updated';

    public const PAYMENT_COMPLETED = 'payment.completed';

    public const PAYMENT_REFUNDED = 'payment.refunded';

    public const PAYMENT_DISPUTE_OPENED = 'payment.dispute_opened';

    public const PAYMENT_DISPUTE_RESOLVED = 'payment.dispute_resolved';

    public const MODERATION_ITEM_ARRIVED = 'moderation.item_arrived';

    public const COMMENT_PUBLISHED = 'comment.published';

    public const PLAYER_LINKED = 'player.linked';

    public const PLAYER_UNLINKED = 'player.unlinked';

    public const PURCHASE_COMPLETED = 'purchase.completed';

    public const PURCHASE_REFUNDED = 'purchase.refunded';

    public const ANY = '*';

    /** @var array<string, string> event => description */
    public const CATALOGUE = [
        self::USER_REGISTERED => 'A new user finished registration',
        self::USER_UPDATED => 'A user profile was changed',
        self::PAYMENT_COMPLETED => 'A payment was completed successfully',
        self::PAYMENT_REFUNDED => 'A payment was refunded, in full or in part',
        self::PAYMENT_DISPUTE_OPENED => 'The payer disputed a payment with their bank',
        self::PAYMENT_DISPUTE_RESOLVED => 'A payment dispute was won or lost',
        self::MODERATION_ITEM_ARRIVED => 'A new record arrived in a moderation queue',
        self::COMMENT_PUBLISHED => 'A comment became visible to everyone',
        self::PLAYER_LINKED => 'A game identity was linked to a site account',
        self::PLAYER_UNLINKED => 'A game identity was unlinked from a site account',
        self::PURCHASE_COMPLETED => 'Something was bought for the site balance',
        self::PURCHASE_REFUNDED => 'The money of a balance purchase was returned',
    ];

    /** @var array<string, array{title: string, permission: ?string, present: ?callable}> */
    private static array $registered = [];

    /**
     * Declares a module's event so a subscription can name it. `$permission` gates who is offered it; `$present` renders it for non-JSON formats
     * as `fn(array $payload, string $locale): WebhookCard`.
     *
     * @throws InvalidArgumentException on a malformed name or one the core owns
     */
    public static function register(
        string $event,
        string $titleKey,
        ?string $permission = null,
        ?callable $present = null,
    ): void {
        if (preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $event) !== 1 || isset(self::CATALOGUE[$event])) {
            throw new InvalidArgumentException("Webhook event '{$event}' is malformed or reserved.");
        }

        self::$registered[$event] = ['title' => $titleKey, 'permission' => $permission, 'present' => $present];
    }

    /** @internal tests */
    public static function forget(string $event): void
    {
        unset(self::$registered[$event]);
    }

    /** @return list<string> */
    public static function all(): array
    {
        return [...array_keys(self::CATALOGUE), ...array_keys(self::$registered)];
    }

    public static function isValid(string $event): bool
    {
        return $event === self::ANY || isset(self::CATALOGUE[$event]) || isset(self::$registered[$event]);
    }

    public static function label(string $event): string
    {
        if (isset(self::$registered[$event])) {
            return (string) __(self::$registered[$event]['title']);
        }

        // Plain words first; the core's own phrases live with the admin screen that lists them.
        $key = 'admin-api-integrations.webhooks.events.' . str_replace('.', '_', $event);
        $label = (string) __($key);

        return $label === $key ? self::CATALOGUE[$event] ?? $event : $label;
    }

    /** Translation key of a registered event's title; null for the core's own events. */
    public static function titleKey(string $event): ?string
    {
        return self::$registered[$event]['title'] ?? null;
    }

    public static function permission(string $event): ?string
    {
        return self::$registered[$event]['permission'] ?? null;
    }

    public static function presenter(string $event): ?callable
    {
        return self::$registered[$event]['present'] ?? null;
    }

    /**
     * Keep only known event names (or '*'), deduped.
     *
     * @param array<mixed> $requested
     * @return list<string>
     */
    public static function sanitize(array $requested): array
    {
        $clean = [];
        foreach ($requested as $event) {
            if (is_string($event) && self::isValid(trim($event)) && !in_array(trim($event), $clean, true)) {
                $clean[] = trim($event);
            }
        }

        return $clean;
    }
}
