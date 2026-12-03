<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Values;

use Flute\Core\Database\Entities\User;

final class BotRequest
{
    public const TELEGRAM = 'telegram';
    public const DISCORD = 'discord';

    /**
     * @param ?User $user the site account linked to the caller, when there is one
     * @param string $externalId the caller's id on the platform
     * @param array<string, string> $args option values, then the pressed button's own arguments
     * @param ?string $button name of the pressed button; null for the command itself
     * @param bool $public true in a group chat or a server channel: others read the answer unless it is private
     */
    public function __construct(
        public readonly string $platform,
        public readonly ?User $user,
        public readonly string $externalId,
        public readonly string $name = '',
        public readonly array $args = [],
        public readonly ?string $button = null,
        public readonly bool $public = false,
    ) {
    }

    public function arg(string $name, string $default = ''): string
    {
        return $this->args[$name] ?? $default;
    }
}
