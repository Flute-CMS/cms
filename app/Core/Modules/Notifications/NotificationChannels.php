<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Contracts\DeliveryChannel;
use Flute\Core\Modules\Notifications\Contracts\JoinsTemplatesByDefault;
use InvalidArgumentException;

/**
 * Delivery channels modules add beside the core's (in-app, e-mail, Telegram); a registered one appears everywhere by itself.
 */
final class NotificationChannels
{
    private const CORE = ['inapp', 'email', 'telegram'];

    /** @var array<string, DeliveryChannel> */
    private array $channels = [];

    public function register(DeliveryChannel $channel): void
    {
        $key = $channel->key();
        if (preg_match('/^[a-z][a-z0-9_]{1,31}$/', $key) !== 1 || in_array($key, self::CORE, true)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a key a delivery channel may take.', $key));
        }

        $this->channels[$key] = $channel;
    }

    public function get(string $key): ?DeliveryChannel
    {
        return $this->channels[$key] ?? null;
    }

    /** @return array<string, DeliveryChannel> */
    public function all(): array
    {
        return $this->channels;
    }

    /**
     * The channels a template goes to: the stored ones, plus a module's channel that joins it out of the box until
     * the admin edits the template.
     *
     * @return list<string>
     */
    public function of(NotificationTemplate $template): array
    {
        $channels = $template->storedChannels();
        if ($template->is_customized || !isset($template->key)) {
            return $channels;
        }

        foreach ($this->channels as $key => $channel) {
            if (
                $channel instanceof JoinsTemplatesByDefault
                && !in_array($key, $channels, true)
                && $channel->joinsByDefault($template->key)
            ) {
                // A template that names no channel goes to the bell; that stays.
                $channels = [...( $channels ?: ['inapp'] ), $key];
            }
        }

        return $channels;
    }
}
