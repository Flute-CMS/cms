<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WebhookSubscription;
use Flute\Core\Modules\Payments\Events\PurchaseCompletedEvent;
use Flute\Core\Queue\Jobs\WebhookDeliveryJob;
use Flute\Core\Webhooks\DiscordBody;
use Flute\Core\Webhooks\WebhookEvents;
use Flute\Core\Webhooks\WebhookService;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

/**
 * One delivery against a faked network: what is sent and what a failing receiver leaves on the subscription; a Discord subscription talks only to Discord.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WebhookDeliveryIntegrationTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $created = [];

    protected function tearDown(): void
    {
        foreach ($this->created as $id) {
            WebhookSubscription::findByPK($id)?->delete();
        }

        parent::tearDown();
    }

    public function test_a_json_delivery_is_signed_and_clears_earlier_failures(): void
    {
        $this->boot();
        $made = ( new WebhookService() )->register(null, 'https://8.8.8.8/hook', ['*']);
        $sub = $this->track($made['subscription']);
        $sub->failureCount = 3;
        $sub->saveOrFail();

        self::assertInstanceOf(WebhookDeliveryJob::class, app(WebhookDeliveryJob::class), 'the queue builds the job');

        $mock = new MockHandler([new Response(204)]);
        $this->job($mock)->handle($this->payload($sub));

        $request = $mock->getLastRequest();
        self::assertNotNull($request);
        self::assertSame('https://8.8.8.8/hook', (string) $request->getUri());
        self::assertSame(
            'sha256=' . hash_hmac('sha256', (string) $request->getBody(), $made['secret']),
            $request->getHeaderLine('X-Flute-Signature'),
        );
        self::assertSame('unit.event', json_decode((string) $request->getBody(), true)['event']);

        $fresh = $this->reload($sub);
        self::assertSame('json', $fresh->format);
        self::assertSame(0, $fresh->failureCount);
        self::assertSame(204, $fresh->lastStatus);
    }

    public function test_a_subscription_whose_secret_cannot_be_read_sends_nothing_unsigned(): void
    {
        $this->boot();
        $sub = $this->track(( new WebhookService() )->register(null, 'https://8.8.8.8/hook', ['*'])['subscription']);
        $sub->secret = 'not-a-ciphertext';
        $sub->saveOrFail();

        $mock = new MockHandler([new Response(204)]);
        $this->job($mock)->handle($this->payload($sub));

        self::assertNull($mock->getLastRequest());
        $fresh = $this->reload($sub);
        self::assertSame(1, $fresh->failureCount);
        self::assertNotNull($fresh->lastError);
    }

    public function test_a_failing_receiver_is_recorded_retried_and_finally_paused(): void
    {
        $this->boot();
        $sub = $this->track(( new WebhookService() )->register(null, 'https://8.8.8.8/hook', ['*'])['subscription']);
        $sub->failureCount = (int) config('api.webhooks.max_failures', 15) - 2;
        $sub->saveOrFail();

        $mock = new MockHandler([
            new Response(500),
            new ConnectException('timed out', new Request('POST', 'https://8.8.8.8/hook')),
            new Response(200),
        ]);

        foreach ([500, null] as $status) {
            $caught = null;
            try {
                $this->job($mock)->handle($this->payload($sub));
            } catch (RuntimeException $e) {
                $caught = $e;
            }
            self::assertSame(
                "Webhook delivery to subscription {$sub->id} failed.",
                $caught?->getMessage(),
                'A failed delivery must throw so the queue retries it.',
            );

            self::assertSame($status, $this->reload($sub)->lastStatus);
        }

        self::assertFalse($this->reload($sub)->active);

        $this->job($mock)->handle($this->payload($sub));
        self::assertCount(1, $mock);
    }

    public function test_a_rate_limited_delivery_waits_as_told_and_is_not_a_failure(): void
    {
        $this->boot();
        $sub = $this->track(( new WebhookService() )->register(null, 'https://8.8.8.8/hook', ['*'])['subscription']);
        $sub->failureCount = (int) config('api.webhooks.max_failures', 15) - 1;
        $sub->saveOrFail();
        $queued = static fn(): array => array_map(static fn(array $row): array => [
            (int) ( json_decode((string) $row['payload'], true)['postponed'] ?? 0 ),
            strtotime((string) $row['available_at']) - time(),
        ], db()->select('payload', 'available_at')->from('queue_jobs')->where('type', WebhookDeliveryJob::class)->where('payload', 'REGEXP', self::jsonNumber('subscription_id', $sub->id))->orderBy('id')->fetchAll());

        try {
            $mock = new MockHandler([
                new Response(429, ['Retry-After' => '7']),
                new Response(429, ['Retry-After' => '86400']),
                new Response(429),
            ]);
            $this->job($mock)->handle($this->payload($sub));
            $this->job($mock)->handle($this->payload($sub));

            $fresh = $this->reload($sub);
            self::assertSame([true, 14, 429], [$fresh->active, $fresh->failureCount, $fresh->lastStatus]);
            [$first, $capped] = $queued();
            self::assertSame(1, $first[0]);
            self::assertEqualsWithDelta(7, $first[1], 2);
            self::assertEqualsWithDelta(300, $capped[1], 2);

            $caught = null;
            try {
                $this->job($mock)->handle(['postponed' => 5] + $this->payload($sub));
            } catch (RuntimeException $e) {
                $caught = $e;
            }
            self::assertSame(
                [RuntimeException::class, "Webhook delivery to subscription {$sub->id} failed."],
                [$caught ? $caught::class : null, $caught?->getMessage()],
                'A receiver that keeps answering 429 must end as a failure.',
            );
            self::assertSame([false, 'HTTP 429'], [$this->reload($sub)->active, $this->reload($sub)->lastError]);
            self::assertCount(2, $queued());
        } finally {
            db()
                ->delete('queue_jobs')
                ->where('type', WebhookDeliveryJob::class)
                ->where('payload', 'REGEXP', self::jsonNumber('subscription_id', $sub->id))
                ->run();
        }
    }

    public function test_a_discord_subscription_is_refused_any_other_host_before_a_request_is_made(): void
    {
        $this->boot();

        $caught = null;
        try {
            ( new WebhookService() )->register(
                null,
                'https://8.8.8.8/api/webhooks/1/t',
                ['*'],
                WebhookService::DISCORD,
            );
        } catch (InvalidArgumentException $e) {
            $caught = $e;
        }
        self::assertSame(
            'A Discord webhook URL looks like https://discord.com/api/webhooks/….',
            $caught?->getMessage(),
            'Registration must refuse a non-Discord address.',
        );

        // A row edited behind the service's back is still stopped at send time.
        $sub = $this->track(( new WebhookService() )->register(null, 'https://8.8.8.8/hook', ['*'])['subscription']);
        $sub->format = WebhookService::DISCORD;
        $sub->saveOrFail();

        $mock = new MockHandler([new Response(204)]);

        $caught = null;
        try {
            $this->job($mock)->handle($this->payload($sub));
        } catch (RuntimeException $e) {
            $caught = $e;
        }
        self::assertSame(
            [RuntimeException::class, "Webhook delivery to subscription {$sub->id} failed."],
            [$caught ? $caught::class : null, $caught?->getMessage()],
            'Delivery must fail.',
        );
        self::assertCount(1, $mock, 'no request left the site');

        $fresh = $this->reload($sub);
        self::assertSame('A Discord webhook URL looks like https://discord.com/api/webhooks/….', $fresh->lastError);
        self::assertSame(1, $fresh->failureCount);
        self::assertSame('https://8.8.8.8/…', $fresh->safeUrl());
    }

    public function test_an_event_without_a_presenter_reads_as_its_title_and_a_link(): void
    {
        $this->boot();

        $embed = DiscordBody::build(
            WebhookEvents::PAYMENT_COMPLETED,
            ['url' => 'https://site.test/p/1'],
            'en',
        )['embeds'][0];

        self::assertNotSame('', $embed['title']);
        self::assertSame('https://site.test/p/1', $embed['url']);
        self::assertArrayNotHasKey('description', $embed);

        WebhookEvents::register('unit_delivery.broken', 'x.y', null, static fn() => throw new RuntimeException('boom'));

        try {
            $embed = DiscordBody::build('unit_delivery.broken', [], 'en')['embeds'][0];
            self::assertArrayNotHasKey('description', $embed);
            self::assertSame('x.y', $embed['title']);
        } finally {
            WebhookEvents::forget('unit_delivery.broken');
        }
    }

    public function test_a_purchase_announced_again_by_the_outbox_relay_is_delivered_once(): void
    {
        $this->boot();
        $sub = $this->track(( new WebhookService() )->register(null, 'https://8.8.8.8/hook', ['*'])['subscription']);
        $buyer = new User();
        $buyer->id = 1;
        $buyer->name = 'Buyer';
        $ledgerId = random_int(1_000_000, PHP_INT_MAX);
        $queued = static fn(): int => count(
            db()
                ->select('id')
                ->from('queue_jobs')
                ->where('type', WebhookDeliveryJob::class)
                ->where('payload', 'REGEXP', self::jsonNumber('subscription_id', $sub->id))
                ->fetchAll(),
        );

        try {
            foreach ([$ledgerId, $ledgerId, $ledgerId + 1] as $row) {
                events()->dispatch(
                    new PurchaseCompletedEvent($buyer, 10.0, 'webhook_test', 'order-1', 1, $row),
                    PurchaseCompletedEvent::NAME,
                );
            }

            self::assertSame(2, $queued(), 'one delivery per ledger row, however many times it is announced');
        } finally {
            db()
                ->delete('queue_jobs')
                ->where('payload', 'REGEXP', self::jsonNumber('subscription_id', $sub->id))
                ->run();
        }
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
    }

    private function job(MockHandler $mock): WebhookDeliveryJob
    {
        return new WebhookDeliveryJob(new WebhookService(), $mock);
    }

    private function track(WebhookSubscription $sub): WebhookSubscription
    {
        $this->created[] = $sub->id;

        return $sub;
    }

    private function reload(WebhookSubscription $sub): WebhookSubscription
    {
        $fresh = WebhookSubscription::query()->where('id', $sub->id)->fetchOne();
        self::assertInstanceOf(WebhookSubscription::class, $fresh);

        return $fresh;
    }

    /** @return array<string, mixed> */
    private function payload(WebhookSubscription $sub): array
    {
        return ['subscription_id' => $sub->id, 'event' => 'unit.event', 'data' => ['a' => 1], 'delivery_id' => 'd1'];
    }
}
