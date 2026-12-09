<?php

declare(strict_types = 1);

namespace Flute\Core\Webhooks;

use DateTimeImmutable;
use Flute\Core\Api\Http\Controllers\WebhookApiController;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WebhookSubscription;
use Flute\Core\Queue\Jobs\WebhookDeliveryJob;
use Flute\Core\Queue\QueueService;
use Flute\Core\Resilience\PublicHost;
use Flute\Core\Webhooks\Events\WebhookEventFired;
use InvalidArgumentException;
use Throwable;

/**
 * Registers webhook subscriptions and fans each event out to them as queued deliveries (never blocking the request).
 * URLs are checked up front as public https endpoints, so a subscription cannot reach internal hosts (SSRF).
 */
final class WebhookService
{
    public const JSON = 'json';

    public const DISCORD = 'discord';

    public const FORMATS = [self::JSON, self::DISCORD];

    /**
     * @param array<mixed> $events
     * @return array{subscription: WebhookSubscription, secret: string}
     */
    public function register(?User $owner, string $url, array $events, string $format = self::JSON): array
    {
        $this->assertDeliverable($url, $format);

        $clean = WebhookEvents::sanitize($events);
        if ($clean === []) {
            throw new InvalidArgumentException('No valid events supplied.');
        }

        $secret = self::newSecret();

        $sub = new WebhookSubscription();
        $sub->url = $url;
        $sub->events = $clean;
        $sub->format = $format;
        $sub->secret = (string) encrypt()->encryptString($secret);
        $sub->active = true;
        $sub->user = $owner;
        $sub->createdAt = new DateTimeImmutable();
        $sub->saveOrFail();

        return ['subscription' => $sub, 'secret' => $secret];
    }

    /** Replaces the signing secret; the old one stops verifying at once. Returns the new plaintext. */
    public function rotateSecret(WebhookSubscription $sub): string
    {
        $secret = self::newSecret();
        $sub->secret = (string) encrypt()->encryptString($secret);
        $sub->saveOrFail();

        return $secret;
    }

    private static function newSecret(): string
    {
        return 'whsec_' . bin2hex(random_bytes(24));
    }

    /** Fan an event out to all subscribers. Safe to call from a listener. */
    public function dispatch(string $event, array $payload): int
    {
        try {
            events()->dispatch(new WebhookEventFired($event, $payload), WebhookEventFired::NAME);
        } catch (Throwable $e) {
            logs()->warning('webhook.listener_failed: ' . $e->getMessage(), ['event' => $event]);
        }

        if (!(bool) config('api.webhooks.enabled', true)) {
            return 0;
        }

        $queue = app(QueueService::class);
        $count = 0;

        foreach (WebhookSubscription::query()->where('active', true)->load('user')->fetchAll() as $sub) {
            if (!$sub->subscribesTo($event) || !$this->ownerMayReceive($sub)) {
                continue;
            }

            try {
                $queue->push(WebhookDeliveryJob::class, [
                    'subscription_id' => $sub->id,
                    'event' => $event,
                    'data' => $payload,
                    'delivery_id' => bin2hex(random_bytes(16)),
                ]);
                $count++;
            } catch (Throwable $e) {
                logs()->warning('webhook.dispatch_failed: ' . $e->getMessage());
            }
        }

        return $count;
    }

    /**
     * Events carry every user's data, so a subscription receives them only while its owner is a site admin.
     */
    private function ownerMayReceive(WebhookSubscription $sub): bool
    {
        return $sub->user === null || $sub->user->hasPermission(WebhookApiController::PERMISSION);
    }

    /** @return list<array<string, mixed>> */
    public function listFor(?User $owner): array
    {
        $query = WebhookSubscription::query()->orderBy('created_at', 'DESC');
        if ($owner !== null) {
            $query->where('user_id', $owner->id);
        }

        return array_map(static fn(WebhookSubscription $s): array => [
            'id' => $s->id,
            'url' => $s->url,
            'events' => $s->events,
            'format' => $s->format,
            'active' => $s->active,
            'failure_count' => $s->failureCount,
            'last_status' => $s->lastStatus,
            'created_at' => $s->createdAt->format(DATE_ATOM),
        ], $query->fetchAll());
    }

    public function delete(?User $owner, int $id): bool
    {
        $sub = WebhookSubscription::findByPK($id);

        if (!$sub instanceof WebhookSubscription) {
            return false;
        }

        if ($owner !== null && ( $sub->user->id ?? null ) !== $owner->id) {
            return false;
        }

        try {
            $sub->delete();
        } catch (Throwable $e) {
            logs()->warning('webhook.delete_failed: ' . $e->getMessage());

            return false;
        }

        return true;
    }

    /**
     * {@see self::assertSafeUrl()} plus the format's own rule: a Discord delivery
     * goes only to a Discord webhook address.
     *
     * @return list<string> the resolved public addresses
     */
    public function assertDeliverable(string $url, string $format): array
    {
        if (!in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException('Unknown webhook format.');
        }

        if ($format === self::DISCORD && !DiscordBody::accepts($url)) {
            throw new InvalidArgumentException('A Discord webhook URL looks like https://discord.com/api/webhooks/….');
        }

        return $this->assertSafeUrl($url);
    }

    /**
     * Reject anything that is not a plain public https URL — no other schemes, no
     * credentials, and a host whose every resolved address (A + AAAA) is public.
     * Called at registration and again right before each delivery (DNS may change).
     *
     * @return list<string> the resolved public addresses
     */
    public function assertSafeUrl(string $url): array
    {
        $parts = parse_url($url);

        if ($parts === false || ( $parts['scheme'] ?? '' ) !== 'https' || !isset($parts['host'])) {
            throw new InvalidArgumentException('The webhook URL must be an absolute https:// URL.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('The webhook URL must not contain credentials.');
        }

        $ips = PublicHost::resolve($parts['host']);

        if ($ips === null) {
            throw new InvalidArgumentException('The webhook URL must resolve to a public address.');
        }

        return $ips;
    }
}
