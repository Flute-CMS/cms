<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Flute\Core\Database\Entities\WebhookSubscription;
use Flute\Core\Queue\Contracts\JobInterface;
use Flute\Core\Queue\QueueService;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Resilience\PublicHost;
use Flute\Core\Webhooks\DiscordBody;
use Flute\Core\Webhooks\WebhookService;
use RuntimeException;
use Throwable;

/**
 * Delivers one event to one subscription. The body is HMAC-SHA256 signed with the
 * subscription secret (`X-Flute-Signature: sha256=…`) so the receiver can verify
 * authenticity; a `discord` subscription gets a message built by {@see DiscordBody}
 * instead, unsigned. A non-2xx / transport failure records the error and re-throws so
 * the queue retries with backoff; after too many consecutive failures the
 * subscription is auto-disabled. A 429 is the receiver's rate limit, not a broken
 * receiver: the delivery is queued again after `Retry-After` and counts as no failure.
 */
final class WebhookDeliveryJob implements JobInterface
{
    private const MAX_POSTPONES = 5;
    private const MAX_WAIT_SECONDS = 300;
    private const DEFAULT_WAIT_SECONDS = 5;

    /** @param callable|null $handler Guzzle handler, tests only */
    public function __construct(
        private readonly WebhookService $webhooks,
        private readonly mixed $handler = null,
    ) {
    }

    public function handle(array $payload): void
    {
        $id = (int) ( $payload['subscription_id'] ?? 0 );
        $sub = WebhookSubscription::findByPK($id);

        if (!$sub instanceof WebhookSubscription || !$sub->active) {
            return;
        }

        $event = (string) ( $payload['event'] ?? '' );
        $delivery = (string) ( $payload['delivery_id'] ?? '' );
        $data = (array) ( $payload['data'] ?? [] );
        $discord = $sub->format === WebhookService::DISCORD;

        // A Discord address is its own secret and the body is a message, so nothing is signed.
        $body = json_encode(
            $discord
                ? DiscordBody::build($event, $data, (string) config('lang.locale', 'en'))
                : ['id' => $delivery, 'event' => $event, 'created' => time(), 'data' => $data],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        $headers = ['Content-Type' => 'application/json', 'User-Agent' => 'Flute-Webhooks/1'];

        if (!$discord) {
            $secret = $sub->signingSecret();
            // Signed with an empty key the receiver could not tell it from a forgery; a retry would not help either.
            if ($secret === '') {
                $this->recordFailure($sub, null, 'The signing secret cannot be read: rotate it.');

                return;
            }

            $headers += [
                'X-Flute-Event' => $event,
                'X-Flute-Delivery' => $delivery,
                'X-Flute-Signature' => 'sha256=' . hash_hmac('sha256', (string) $body, $secret),
            ];
        }

        try {
            // Re-resolve at send time (DNS rebinding) and pin curl to the checked addresses.
            $ips = $this->webhooks->assertDeliverable($sub->url, $sub->format);
            $host = (string) parse_url($sub->url, PHP_URL_HOST);
            $port = (int) ( parse_url($sub->url, PHP_URL_PORT) ?? 443 );
            $pin = implode(',', array_map(static fn(string $ip): string => str_contains($ip, ':')
                ? "[{$ip}]"
                : $ip, $ips));

            // Discord is one service behind the shared breaker; receivers' own endpoints are
            // unrelated hosts, so one dead endpoint must not open a circuit for the rest.
            $http = $discord ? OutboundHttp::global() : app(OutboundHttp::class);

            $client = $http->make($discord ? 'discord_webhook' : 'webhooks', [
                'timeout' => (int) config('api.webhooks.timeout', 5),
                'connect_timeout' => 3,
                'handler' => $this->handler ?? PublicHost::transport(),
            ]);

            $response = $client->request('POST', $sub->url, [
                'body' => $body,
                'http_errors' => false,
                'allow_redirects' => false,
                'curl' => defined('CURLOPT_RESOLVE') ? [\CURLOPT_RESOLVE => ["{$host}:{$port}:{$pin}"]] : [],
                'headers' => $headers,
            ]);

            $status = $response->getStatusCode();

            if ($status >= 200 && $status < 300) {
                $this->recordSuccess($sub, $status);

                return;
            }

            if ($status === 429 && $this->postpone($payload, $response->getHeaderLine('Retry-After'))) {
                $sub->lastStatus = $status;
                $this->save($sub);

                return;
            }

            $this->recordFailure($sub, $status, "HTTP {$status}");
        } catch (Throwable $e) {
            $this->recordFailure($sub, null, $e->getMessage());
        }

        // Re-throw so the queue retries; exhausted retries land in the DLQ.
        throw new RuntimeException("Webhook delivery to subscription {$sub->id} failed.");
    }

    /** @param array<string, mixed> $payload */
    private function postpone(array $payload, string $retryAfter): bool
    {
        $postponed = (int) ( $payload['postponed'] ?? 0 );
        if ($postponed >= self::MAX_POSTPONES) {
            return false;
        }

        $date = strtotime($retryAfter);
        $wait = match (true) {
            is_numeric($retryAfter) => (int) ceil((float) $retryAfter),
            $date !== false => $date - time(),
            default => self::DEFAULT_WAIT_SECONDS,
        };
        app(QueueService::class)->push(
            self::class,
            ['postponed' => $postponed + 1] + $payload,
            max(1, min(self::MAX_WAIT_SECONDS, $wait)),
        );

        return true;
    }

    private function recordSuccess(WebhookSubscription $sub, int $status): void
    {
        $sub->failureCount = 0;
        $sub->lastStatus = $status;
        $sub->lastError = null;
        $this->save($sub);
    }

    private function recordFailure(WebhookSubscription $sub, ?int $status, string $error): void
    {
        $sub->failureCount++;
        $sub->lastStatus = $status;
        $sub->lastError = mb_substr($error, 0, 250);

        if ($sub->failureCount >= (int) config('api.webhooks.max_failures', 15)) {
            $sub->active = false;
        }

        $this->save($sub);
    }

    private function save(WebhookSubscription $sub): void
    {
        try {
            $sub->saveOrFail();
        } catch (Throwable $e) {
            logs()->warning('webhook.record_failed: ' . $e->getMessage());
        }
    }
}
