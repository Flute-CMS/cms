<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Discord;

use Flute\Core\Auth\SocialAccounts;
use Flute\Core\Bots\Render\DiscordRenderer;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Notifications\Contracts\ChannelSetup;
use Flute\Core\Modules\Notifications\Contracts\DeliveryChannel;

/** Notifications as a direct message from the site's bot to a user who linked Discord. */
final class DiscordChannel implements DeliveryChannel, ChannelSetup
{
    public function __construct(
        private readonly SocialAccounts $accounts,
    ) {
    }

    public function key(): string
    {
        return 'discord';
    }

    public function label(): string
    {
        return 'bots.discord.channel';
    }

    /** Nobody can link Discord until its sign-in is switched on, and nothing is sent without the bot token. */
    public function setupUrl(): ?string
    {
        $ready =
            DiscordApi::settings()['token'] !== ''
            && SocialNetwork::findOne(['key' => DiscordApi::PROVIDER, 'enabled' => true]) !== null;

        return $ready ? null : url('/admin/discord')->get();
    }

    public function available(User $user): bool
    {
        return (
            DiscordApi::settings()['token'] !== ''
            && $this->accounts->externalId($user, DiscordApi::PROVIDER) !== null
        );
    }

    public function send(User $user, string $title, string $body, ?string $url): void
    {
        $recipient = $this->accounts->externalId($user, DiscordApi::PROVIDER);
        if ($recipient !== null) {
            self::deliver(DiscordApi::configured(), $recipient, $title, $body, $url, $user->locale);
        }
    }

    /**
     * @param ?string $url absolute or site-relative
     * @throws DiscordApiException the user shares no server with the bot or closed direct messages, among others
     */
    public static function deliver(
        DiscordApi $api,
        string $recipient,
        string $title,
        string $body,
        ?string $url,
        ?string $locale = null,
    ): void {
        self::push($api, $recipient, self::notice($title, $body, $url, [], $locale), '');
    }

    /**
     * @param ?string $url absolute or site-relative
     * @param list<BotButton> $buttons
     */
    public static function notice(
        string $title,
        string $body,
        ?string $url,
        array $buttons = [],
        ?string $locale = null,
    ): BotReply {
        // Only real tags are dropped: strip_tags() would also eat text like "<3".
        $plain = static fn(string $text): string => trim(html_entity_decode(
            (string) preg_replace('~</?[a-z][^>]*>~i', '', $text),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8',
        ));

        if ($url !== null && $url !== '') {
            $buttons[] = BotButton::link(
                __('bots.discord.open', [], $locale),
                str_starts_with($url, '/') ? (string) url($url) : $url,
            );
        }

        return BotReply::make($plain($title), $plain($body))->buttons(...$buttons);
    }

    /** @throws DiscordApiException */
    public function sendReply(User $user, BotReply $reply, string $command): void
    {
        $recipient = $this->accounts->externalId($user, DiscordApi::PROVIDER);
        if ($recipient !== null) {
            self::push(DiscordApi::configured(), $recipient, $reply, $command);
        }
    }

    /**
     * A direct message drawn from a bot answer; its buttons call `$command`.
     *
     * @throws DiscordApiException
     */
    public static function push(DiscordApi $api, string $recipient, BotReply $reply, string $command): void
    {
        $channel = $api->call('POST', '/users/@me/channels', ['recipient_id' => $recipient]);
        if (!is_array($channel) || !is_scalar($channel['id'] ?? null)) {
            throw new DiscordApiException(DiscordApiException::API, 'Discord opened no direct message channel.');
        }

        $api->call('POST', '/channels/' . $channel['id'] . '/messages', DiscordRenderer::message($reply, $command));
    }
}
