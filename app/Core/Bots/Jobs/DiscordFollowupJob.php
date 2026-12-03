<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Jobs;

use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Render\DiscordRenderer;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\User;
use Flute\Core\Queue\Contracts\JobInterface;
use Flute\Core\Resilience\Locks;
use Flute\Core\Resilience\OutboundHttp;
use GuzzleHttp\ClientInterface;
use RuntimeException;

/** Runs a deferred Discord command and puts its answer in place of the «thinking…» Discord shows. */
final class DiscordFollowupJob implements JobInterface
{
    private const TOKEN_TTL = 900;

    /** The HTTP client of the follow-up; a test puts a recording one here. */
    public static ?ClientInterface $client = null;

    public function __construct(
        private readonly BotCommands $commands,
    ) {
    }

    /** @param array<string, mixed> $payload {application, token, interaction, user, caller, name, args, button, public} */
    public function handle(array $payload): void
    {
        $name = (string) ( $payload['name'] ?? '' );
        // A redelivered job must not run the command again: one run per interaction, its answer kept until the token dies.
        $answerKey = 'bots.discord.followup.' . sha1((string) ( $payload['interaction'] ?? $payload['token'] ?? '' ));
        $data = cache()->get($answerKey);
        if (!is_array($data)) {
            $runKey = $answerKey . '.run';
            if (!( Locks::once($runKey, self::TOKEN_TTL) ?? Locks::acquire($runKey, self::TOKEN_TTL) !== null )) {
                logs()->warning('Discord follow-up already ran without a stored answer', ['command' => $name]);

                return;
            }
            $data = $this->answer($payload, $name);
            cache()->set($answerKey, $data, self::TOKEN_TTL);
        }

        // The interaction's token is the whole authorisation of this address: no bot token is needed or sent.
        $client = self::$client ?? OutboundHttp::client('discord_bot', DiscordApi::settings()['proxy']);
        $response = $client->request(
            'PATCH',
            DiscordApi::BASE
            . '/webhooks/'
            . rawurlencode((string) $payload['application'])
            . '/'
            . rawurlencode((string) $payload['token'])
            . '/messages/@original',
            ['json' => $data, 'http_errors' => false],
        );
        $status = $response->getStatusCode();
        if ($status === 429 || $status >= 500) {
            // The token lives fifteen minutes: the queue's retry is worth it.
            throw new RuntimeException('Discord follow-up: HTTP ' . $status);
        }
        if ($status >= 400) {
            logs()->warning('Discord follow-up refused', ['status' => $status, 'command' => $name]);
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function answer(array $payload, string $name): array
    {
        $user = (int) ( $payload['user'] ?? 0 ) > 0 ? User::findByPK((int) $payload['user']) : null;
        $reply = $this->commands->run(
            new BotRequest(
                BotRequest::DISCORD,
                $user,
                (string) ( $payload['caller'] ?? '' ),
                $name,
                array_map('strval', (array) ( $payload['args'] ?? [] )),
                isset($payload['button']) ? (string) $payload['button'] : null,
                (bool) ( $payload['public'] ?? false ),
            ),
        );
        if ($reply->form !== []) {
            // A form is shown only in answer to the call itself, never after «thinking…».
            $reply = BotReply::make('', __('bots.errors.failed'))->tone(BotReply::TONE_BAD)->private();
        }
        $data = DiscordRenderer::message($reply, $name);
        // Whether the answer is private was fixed by the acknowledgement; an edit takes no ephemeral flag.
        $data['flags'] &= ~DiscordRenderer::FLAG_EPHEMERAL;

        return $data;
    }
}
