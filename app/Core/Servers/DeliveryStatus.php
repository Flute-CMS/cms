<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Flute\Core\Database\Entities\CommandDelivery;

/**
 * How a delivery reads to a person: modules show this badge and link to the shared deliveries screen.
 */
final class DeliveryStatus
{
    private const TONES = [
        CommandDelivery::STATUS_DONE => 'success',
        CommandDelivery::STATUS_CLAIMED => 'warning',
        CommandDelivery::STATUS_FAILED => 'danger',
        CommandDelivery::STATUS_EXPIRED => 'danger',
    ];

    private const CODES = [
        'unsupported_action',
        'expired',
        'invalid_args',
        'no_link',
        'no_identity',
        'player_offline',
        'cancelled',
        'claim_lapsed',
        'group_conflict',
        'insufficient_funds',
        'not_ready',
        'inventory_full',
        Contracts\PluginEconomy::PLAYER_IN_GAME,
    ];

    /** Stored text => its code. */
    private const ALIASES = [
        CommandDeliveryQueue::REASON_CLAIM_LAPSED => 'claim_lapsed',
    ];

    /** @return array{status: string, label: string, tone: string, reason: string, url: ?string} */
    public static function describe(?CommandDelivery $delivery): array
    {
        if ($delivery === null) {
            return [
                'status' => 'none',
                'label' => (string) __('gamelink.delivery.status.none'),
                'tone' => 'muted',
                'reason' => '',
                'url' => null,
            ];
        }

        return [
            'status' => $delivery->status,
            'label' => (string) __('gamelink.delivery.status.' . $delivery->status),
            'tone' => self::TONES[$delivery->status] ?? 'muted',
            'reason' => self::reasonLabel($delivery->last_error),
            'url' => (string) url(route('admin.servers.deliveries', [
                'source' => $delivery->source_module,
                'server' => $delivery->server_id,
                'q' => $delivery->dedupe_key ?? '',
            ])),
        ];
    }

    /** A known reason code in the viewer's language; a plugin's own text is shown as it came. */
    public static function reasonLabel(?string $reason): string
    {
        $reason = trim((string) $reason);
        $code = self::ALIASES[$reason] ?? ( in_array($reason, self::CODES, true) ? $reason : null );

        return $code !== null ? (string) __('gamelink.delivery.reason.' . $code) : $reason;
    }

    /** What the delivery asks the server to do, in the viewer's words; a console command is shown as typed, a module's `owner.action` reads `owner.delivery.action`. */
    public static function what(CommandDelivery $delivery): string
    {
        if ($delivery->kind !== CommandDelivery::KIND_ACTION) {
            return (string) __('gamelink.delivery.action.raw', ['command' => $delivery->command]);
        }

        $args = array_filter((array) ( $delivery->payload['args'] ?? [] ), 'is_scalar');
        $replacements = [
            'reason' => (string) ( $args['reason'] ?? '' ),
            'duration' => self::term((int) ( $args['duration'] ?? 0 )),
            'text' => (string) ( $args['text'] ?? $args['title'] ?? '' ),
            'group' => (string) ( $args['group'] ?? '' ),
            'amount' => trim(( $args['amount'] ?? '' ) . ' ' . ( $args['currency'] ?? '' )),
        ];
        $key = 'gamelink.delivery.action.' . $delivery->command;
        $text = (string) __($key, $replacements);
        if ($text === $key && str_contains($delivery->command, '.')) {
            [$owner, $action] = explode('.', $delivery->command, 2);
            $key = $owner . '.delivery.' . $action;
            $text = (string) __($key, $replacements);
        }
        if ($text === $key) {
            $pairs = [];
            foreach ($args as $name => $value) {
                $pairs[] = $name . ': ' . ( is_bool($value) ? (int) $value : $value );
            }

            return trim($delivery->command . ' — ' . implode(', ', $pairs), ' —');
        }

        return rtrim($text, ' :(');
    }

    private static function term(int $seconds): string
    {
        return match (true) {
            $seconds <= 0 => (string) __('gamelink.delivery.term.forever'),
            $seconds < 3600 => (string) __('gamelink.delivery.term.minutes', ['n' => (int) ceil($seconds / 60)]),
            $seconds < 86400 => (string) __('gamelink.delivery.term.hours', ['n' => (int) round($seconds / 3600)]),
            default => (string) __('gamelink.delivery.term.days', ['n' => (int) round($seconds / 86400)]),
        };
    }
}
