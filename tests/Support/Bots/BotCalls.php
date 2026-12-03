<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Bots;

use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Render\DiscordRenderer;
use Flute\Core\Bots\Render\TelegramRenderer;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\User;

/** A module's bot command called through the registry as a messenger would, its answer drawn by both bots. */
trait BotCalls
{
    /** @param array<string, string> $args */
    protected function bot(
        string $name,
        ?User $user,
        array $args = [],
        ?string $button = null,
        string $platform = BotRequest::TELEGRAM,
        string $caller = '700000001',
    ): BotReply {
        $reply = app(BotCommands::class)->run(new BotRequest($platform, $user, $caller, $name, $args, $button));

        self::assertNotSame([], TelegramRenderer::plain($reply, $name));
        self::assertNotSame([], TelegramRenderer::rich($reply, $name));
        self::assertNotSame(
            [],
            $reply->form === [] ? DiscordRenderer::message($reply, $name) : DiscordRenderer::modal($reply, $name),
        );

        return $reply;
    }

    /** Title, text, facts and footer as one string. */
    protected static function said(BotReply $reply): string
    {
        $facts = array_map(static fn(array $f): string => $f['label'] . ': ' . $f['value'], $reply->facts);

        return implode("\n", [$reply->title, ...$reply->text, ...$facts, $reply->footer]);
    }

    protected static function button(BotReply $reply, string $label): BotButton
    {
        foreach ($reply->buttons as $row) {
            foreach ($row as $button) {
                if ($button->label === $label) {
                    return $button;
                }
            }
        }
        self::fail('No button «' . $label . '» in: ' . self::said($reply));
    }
}
