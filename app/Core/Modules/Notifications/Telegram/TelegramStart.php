<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Commands\HelpCommand;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use GuzzleHttp\ClientInterface;

final class TelegramStart
{
    public function __construct(
        private readonly TelegramLinks $links,
        private readonly BotCommands $commands,
        private readonly ?ClientInterface $client = null,
    ) {
    }

    /** @param array{chat: string, code: string, username: ?string} $start */
    public function answer(array $start): BotReply
    {
        $userId = $start['code'] !== '' ? $this->links->consume($start['code']) : null;
        $linked = $userId !== null && TelegramLinks::link($userId, $start['chat'], $start['username']);

        $key = match (true) {
            $linked => 'linked',
            $userId !== null => 'taken',
            $start['code'] !== '' => 'expired',
            default => 'hello',
        };

        $settings = (string) url('/profile/settings?tab=social');
        $text = __('profile.telegram.bot.' . $key, [
            ':site' => (string) config('app.name', ''),
            ':url' => $settings,
        ]);
        $user = TelegramOptions::userOf($start['chat']);
        $request = new BotRequest(BotRequest::TELEGRAM, $user, $start['chat']);

        if ($user === null) {
            return HelpCommand::welcome($request, '', $text)->buttons(BotButton::link(
                __('bots.link_account'),
                $settings,
            ));
        }

        try {
            if ($linked) {
                ( new TelegramSetup($this->client, $this->commands) )->syncChat($start['chat'], $user);
            }
        } catch (TelegramApiException $e) {
            logs()->warning('Telegram staff commands were not set for a chat: ' . $e->reason);
        }

        return HelpCommand::welcome(
            $request,
            __('bots.welcome.title', [':name' => (string) $user->name]),
            ...array_filter([$key === 'hello' ? '' : $text, __('bots.welcome.text')]),
        );
    }
}
