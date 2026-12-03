<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Values;

final class InboxFilter
{
    public const SELECT = 'select';
    public const TOGGLE = 'toggle';

    /**
     * @param array<array-key, string> $options value => label (numeric values arrive as int keys); a toggle has none
     * @param ?string $default value applied until the moderator picks another
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type = self::SELECT,
        public readonly array $options = [],
        public readonly ?string $default = null,
    ) {
    }

    /** The posted value if this filter accepts it, else the default. */
    public function accept(mixed $value): ?string
    {
        if (!is_scalar($value) || (string) $value === '') {
            return $this->default;
        }

        if ($this->type === self::TOGGLE) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : null;
        }

        return isset($this->options[(string) $value]) ? (string) $value : $this->default;
    }
}
