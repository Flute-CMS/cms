<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Settings were written to disk, whoever saved them: the admin, a command, the API.
 * One event per config name.
 */
final class SettingsSavedEvent extends Event
{
    public const NAME = 'flute.settings.saved';

    /**
     * @param string $section config name, the part of a key before the first dot
     * @param list<string> $keys full dotted keys that changed, e.g. `example.address`
     */
    public function __construct(
        public readonly string $section,
        public readonly array $keys,
    ) {
    }

    public function changed(string $key): bool
    {
        return in_array($key, $this->keys, true);
    }
}
