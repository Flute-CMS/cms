<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Contracts;

use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Surfaces\Values\Field;

/**
 * One command of the site's bots, written once and offered by every connected platform.
 * Register it with {@see \Flute\Core\Surfaces\Attributes\BotCommand} or `SurfaceRegistry->add(SurfaceKeys::BOT_COMMAND, …)`.
 */
interface BotCommand
{
    /** `[a-z0-9_]{1,32}`: what the user types after the slash. */
    public function name(): string;

    /** Translation key of a one-line description, up to 100 characters when translated. */
    public function description(): string;

    /**
     * What the command asks for. Discord shows them as slash-command options, Telegram
     * takes the text after the command as the first one.
     *
     * @return list<Field> text, number, select or segment
     */
    public function options(): array;

    /** Site permission the caller's linked account must hold; null = anyone. */
    public function permission(): ?string;

    /** True = only a user whose messenger account is linked to a site account may call it. */
    public function needsAccount(): bool;

    /**
     * Runs for the command itself and again for every button of its replies
     * ({@see BotRequest::$button}).
     */
    public function handle(BotRequest $request): BotReply;
}
