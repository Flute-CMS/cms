<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Controllers;

use Flute\Core\Auth\SocialAccounts;
use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\Discord\DiscordApi;
use Flute\Core\Bots\Discord\DiscordForms;
use Flute\Core\Bots\Discord\DiscordInteractions;
use Flute\Core\Resilience\Locks;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Interactions Endpoint URL of the site's Discord bot. Discord signs every
 * request with the application's key; nothing else authenticates it.
 */
final class DiscordController extends BaseController
{
    private const MAX_AGE = 300;

    /** An interaction token lives this long; a repeat after it could not be answered anyway. */
    private const TOKEN_LIFE = 900;

    /** Discord's own address cannot be throttled by IP: the budget is per caller. */
    private const PER_MINUTE = 10;

    #[Post('/discord/interactions', name: 'discord.interactions', withoutMiddleware: ['csrf', 'maintenance'])]
    public function interactions(FluteRequest $request): Response
    {
        $body = $request->getContent();
        $verified = DiscordInteractions::verify(
            $body,
            (string) $request->headers->get('X-Signature-Ed25519'),
            (string) $request->headers->get('X-Signature-Timestamp'),
            DiscordApi::settings()['public_key'],
        );
        if (!$verified || !self::fresh((string) $request->headers->get('X-Signature-Timestamp'), time())) {
            return response()->make('', 401);
        }

        $interaction = json_decode($body, true);
        if (!is_array($interaction)) {
            return response()->make('', 400);
        }

        return response()->json(self::once($interaction));
    }

    /** A signed request replayed later is refused: the signature covers the moment, not its age. */
    public static function fresh(string $timestamp, int $now): bool
    {
        return ctype_digit($timestamp) && abs($now - (int) $timestamp) <= self::MAX_AGE;
    }

    /**
     * Runs an interaction once: a repeat of the same id gets the stored answer, and a caller
     * past the per-minute budget gets a refusal before any command runs.
     *
     * @param array<string, mixed> $interaction a verified interaction
     * @return array<string, mixed>
     */
    public static function once(array $interaction): array
    {
        $id = is_scalar($interaction['id'] ?? null) ? (string) $interaction['id'] : '';
        $key = 'bots.discord.done.' . sha1($id);
        if ($id !== '' && is_array($done = cache()->get($key))) {
            return $done;
        }
        $lock = $id !== '' ? Locks::acquire($key, 10) : null;
        if ($id !== '' && $lock === null) {
            return DiscordInteractions::refusal('bots.errors.failed');
        }

        try {
            $caller = DiscordInteractions::callerId($interaction);
            // PING, typed suggestions and paging a form are not calls; everything else spends the caller's budget.
            if ($caller !== '' && !self::free($interaction) && !self::withinBudget($caller)) {
                return DiscordInteractions::refusal('bots.errors.too_fast');
            }
            $user = $caller !== '' ? app(SocialAccounts::class)->userBy(DiscordApi::PROVIDER, $caller) : null;
            $answer = app(DiscordInteractions::class)->handle($interaction, $user);
            if ($id !== '') {
                cache()->set($key, $answer, self::TOKEN_LIFE);
            }

            return $answer;
        } finally {
            $lock?->release();
        }
    }

    /** @param array<string, mixed> $interaction */
    private static function free(array $interaction): bool
    {
        $type = (int) ( $interaction['type'] ?? 0 );
        $id = $interaction['data']['custom_id'] ?? null;

        return (
            $type === 1
            || $type === 4
            || $type === 3
            && is_string($id)
            && in_array(BotCallback::decode($id)['button'] ?? null, DiscordForms::REDRAWS, true)
        );
    }

    private static function withinBudget(string $caller): bool
    {
        $key = 'bots.discord.rate.' . $caller . '.' . intdiv(time(), 60);
        $count = (int) cache()->get($key, 0) + 1;
        cache()->set($key, $count, 120);

        return $count <= self::PER_MINUTE;
    }
}
