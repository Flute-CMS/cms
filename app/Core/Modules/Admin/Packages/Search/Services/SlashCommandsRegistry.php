<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Services;

use InvalidArgumentException;

class SlashCommandsRegistry
{
    private static array $commands = [];

    /**
     * @param string $command Command without the leading slash (e.g. 'user')
     * @param string $description Description of the command
     * @param string $icon Icon path
     */
    public static function register(string $command, string $description, string $icon = ''): void
    {
        $command = self::normalizeCommand($command);

        self::$commands[$command] = [
            'command' => '/' . $command,
            'description' => $description,
            'icon' => $icon,
        ];
    }

    public static function all(): array
    {
        return array_values(self::$commands);
    }

    public static function has(string $command): bool
    {
        return self::get($command) !== null;
    }

    public static function get(string $command): ?array
    {
        $command = self::normalizeCommand($command);

        return self::$commands[$command] ?? null;
    }

    public static function clear(): void
    {
        self::$commands = [];
    }

    private static function normalizeCommand(string $command): string
    {
        $command = ltrim(trim($command), '/');

        if ($command === '') {
            throw new InvalidArgumentException('Slash command name cannot be empty.');
        }

        return $command;
    }
}
