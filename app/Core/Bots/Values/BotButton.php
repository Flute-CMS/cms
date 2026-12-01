<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Values;

use Flute\Core\Bots\BotCallback;

final class BotButton
{
    public const PRIMARY = 'primary';
    public const SUCCESS = 'success';
    public const DANGER = 'danger';
    public const PLAIN = 'plain';

    /** @param array<string, string> $args */
    private function __construct(
        public readonly string $label,
        public readonly string $style,
        public readonly ?string $url,
        public readonly ?string $name,
        public readonly array $args,
        public readonly ?string $command = null,
    ) {
    }

    /** Opens an address; `$url` is absolute. */
    public static function link(string $label, string $url): self
    {
        return new self($label, self::PLAIN, $url, null, []);
    }

    public static function command(string $label, string $command, array $args = []): self
    {
        return new self($label, self::PLAIN, null, BotCallback::RUN, $args, $command);
    }

    /**
     * Calls the command again with {@see BotRequest::$button} = `$name`.
     *
     * @param array<string, string> $args short scalars: they travel inside the button
     */
    public static function press(string $label, string $name, array $args = [], string $style = self::PLAIN): self
    {
        if (preg_match('/\A[a-z0-9_]{1,24}\z/', $name) !== 1) {
            throw new \InvalidArgumentException(sprintf('Bot button name "%s" is not [a-z0-9_]{1,24}.', $name));
        }

        return new self(
            $label,
            in_array($style, [self::PRIMARY, self::SUCCESS, self::DANGER], true) ? $style : self::PLAIN,
            null,
            $name,
            $args,
        );
    }
}
