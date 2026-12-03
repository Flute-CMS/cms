<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\DefersReply;
use Flute\Core\Bots\Discord\DiscordInteractions;
use Flute\Core\Bots\Jobs\DiscordFollowupJob;
use Flute\Core\Bots\Render\DiscordRenderer;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DiscordDeferredReplyTest extends IntegrationTestCase
{
    public function test_a_slow_command_is_acknowledged_now_and_its_answer_edits_the_original_response(): void
    {
        $this->bootApp();
        config()->set('queue.default', 'database');
        $registry = app(SurfaceRegistry::class);
        $registry->add(SurfaceKeys::BOT_COMMAND, self::command('slowpoke', private: true));
        $registry->add(SurfaceKeys::BOT_COMMAND, self::command('quickie', private: null));
        $interactions = new DiscordInteractions(new BotCommands($registry));
        // One run per interaction token is remembered in the shared cache: a fixed token would make a rerun a redelivery.
        $run = bin2hex(random_bytes(4));
        $call = static fn(string $name): array => $interactions->handle([
            'type' => 2,
            'application_id' => '1100',
            'token' => 'tok-' . $name . '-' . $run,
            'user' => ['id' => '42'],
            'data' => ['name' => $name, 'options' => [['name' => 'what', 'value' => 'hello']]],
        ], null);
        db()->delete('queue_jobs')->where('type', DiscordFollowupJob::class)->run();

        self::assertSame(['type' => 5, 'data' => ['flags' => DiscordRenderer::FLAG_EPHEMERAL]], $call('slowpoke'));
        self::assertSame(4, $call('quickie')['type'], 'a command that declines to defer answers at once');
        $jobs = db()->select('payload')->from('queue_jobs')->where('type', DiscordFollowupJob::class)->fetchAll();
        self::assertCount(1, $jobs);
        $payload = (array) json_decode((string) $jobs[0]['payload'], true);
        self::assertSame(['1100', 'tok-slowpoke-' . $run, 'slowpoke', ['what' => 'hello']], [
            $payload['application'],
            $payload['token'],
            $payload['name'],
            $payload['args'],
        ]);

        $sent = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], '{}')]));
        $stack->push(Middleware::history($sent));
        DiscordFollowupJob::$client = new Client(['handler' => $stack]);
        ( new DiscordFollowupJob(new BotCommands($registry)) )->handle($payload);

        self::assertCount(1, $sent);
        $request = $sent[0]['request'];
        self::assertSame('PATCH', $request->getMethod());
        self::assertSame(
            '/api/v10/webhooks/1100/tok-slowpoke-' . $run . '/messages/@original',
            $request->getUri()->getPath(),
        );
        self::assertSame('', $request->getHeaderLine('Authorization'), 'the interaction token is the authorisation');
        $body = (array) json_decode((string) $request->getBody(), true);
        self::assertSame(DiscordRenderer::FLAG_COMPONENTS_V2, $body['flags'], 'an edit carries no ephemeral flag');
        self::assertStringContainsString('done: hello', (string) json_encode($body, JSON_UNESCAPED_UNICODE));

        config()->set('queue.default', 'sync');
        self::assertSame(4, $call('slowpoke')['type'], 'an inline queue would answer before the acknowledgement');
    }

    public function test_a_retried_follow_up_sends_the_first_answer_without_running_the_command_again(): void
    {
        $this->bootApp();
        $registry = app(SurfaceRegistry::class);
        $registry->add(SurfaceKeys::BOT_COMMAND, self::command('slowpoke', private: true));
        $payload = [
            'application' => '1100',
            'token' => 'tok-retry-' . bin2hex(random_bytes(4)),
            'name' => 'slowpoke',
            'args' => ['what' => 'first'],
        ];
        $sent = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(500),
            new Response(200, [], '{}'),
            new Response(200, [], '{}'),
        ]));
        $stack->push(Middleware::history($sent));
        DiscordFollowupJob::$client = new Client(['handler' => $stack]);
        $job = new DiscordFollowupJob(new BotCommands($registry));

        $failed = false;
        try {
            $job->handle($payload);
        } catch (\RuntimeException) {
            $failed = true;
        }
        self::assertTrue($failed, 'a server error is left to the queue to retry');
        $job->handle(['args' => ['what' => 'second']] + $payload);

        $job->handle(['args' => ['what' => 'third']] + $payload);

        self::assertCount(3, $sent, 'a job redelivered after a sent answer sends it again');
        self::assertSame((string) $sent[0]['request']->getBody(), (string) $sent[1]['request']->getBody());
        self::assertSame((string) $sent[0]['request']->getBody(), (string) $sent[2]['request']->getBody());
        self::assertStringContainsString('done: first', (string) $sent[2]['request']->getBody());

        cache()->delete('bots.discord.followup.' . sha1($payload['token']));
        $job->handle(['args' => ['what' => 'fourth']] + $payload);
        self::assertCount(3, $sent, 'a run that lost its answer is never run again');
    }

    private static function command(string $name, ?bool $private): BotCommand
    {
        return new class($name, $private) implements BotCommand, DefersReply {
            public function __construct(
                private readonly string $name,
                private readonly ?bool $private,
            ) {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function description(): string
            {
                return 'bots.errors.failed';
            }

            public function options(): array
            {
                return [new \Flute\Core\Surfaces\Values\Field('what', 'bots.errors.failed')];
            }

            public function permission(): ?string
            {
                return null;
            }

            public function needsAccount(): bool
            {
                return false;
            }

            public function handle(BotRequest $request): BotReply
            {
                return BotReply::make('', 'done: ' . $request->arg('what'));
            }

            public function defers(BotRequest $request): ?bool
            {
                return $this->private;
            }
        };
    }
}
