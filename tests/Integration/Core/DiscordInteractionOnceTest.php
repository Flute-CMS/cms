<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Bots\Controllers\DiscordController;
use Flute\Core\Bots\Render\DiscordRenderer;
use Flute\Core\Webhooks\Events\WebhookEventFired;
use Flute\Core\Webhooks\WebhookService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DiscordInteractionOnceTest extends IntegrationTestCase
{
    public function test_a_signed_moment_older_than_five_minutes_is_refused(): void
    {
        self::assertTrue(DiscordController::fresh('1790000000', 1790000000 + 300));
        self::assertFalse(DiscordController::fresh('1790000000', 1790000000 + 301));
        self::assertFalse(DiscordController::fresh('1790000400', 1790000000), 'from the future');
        self::assertFalse(DiscordController::fresh('', 1790000000));
        self::assertFalse(DiscordController::fresh('17e8', 1790000000));
    }

    public function test_a_repeated_interaction_gets_the_stored_answer_and_a_flood_is_refused(): void
    {
        $this->bootApp('/discord/interactions', 'POST');
        // The budget is per minute of the clock: eleven calls must not straddle its turn.
        if (( time() % 60 ) > 50) {
            sleep(61 - ( time() % 60 ));
        }
        $caller = (string) random_int(10 ** 15, 10 ** 16);
        $call = static fn(string $id): array => DiscordController::once([
            'id' => $id,
            'type' => 2,
            'member' => ['user' => ['id' => $caller]],
            'data' => ['name' => 'no_such_command_here'],
        ]);

        $first = $call('i-' . $caller . '-0');
        self::assertSame(DiscordRenderer::FLAG_EPHEMERAL, $first['data']['flags'] & DiscordRenderer::FLAG_EPHEMERAL);
        for ($i = 0; $i < 5; $i++) {
            self::assertSame($first, $call('i-' . $caller . '-0'), 'a repeat is the stored answer, not a new call');
        }
        for ($i = 1; $i < 10; $i++) {
            $call('i-' . $caller . '-' . $i);
        }
        $flood = json_encode($call('i-' . $caller . '-10'), JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString((string) __('bots.errors.too_fast'), (string) $flood);
    }

    public function test_every_dispatched_webhook_event_is_heard_in_process(): void
    {
        $this->bootApp();
        $heard = [];
        events()->addListener(WebhookEventFired::NAME, static function (WebhookEventFired $e) use (&$heard): void {
            $heard[] = [$e->event, $e->payload];
        });

        app(WebhookService::class)->dispatch('example.thing.done', ['id' => 7]);

        self::assertSame([['example.thing.done', ['id' => 7]]], $heard);
    }
}
