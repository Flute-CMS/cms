<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Values;

/** A decision over a reported object that its module carries out: hide, delete, restore. */
final class ModerationAction
{
    /**
     * @param string $key lowercase letters, digits and `_`
     * @param string $label a translation key or plain text
     * @param bool $danger cannot be undone: never run over a selection
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly bool $danger = false,
        public readonly string $icon = 'sl.linear.eye-closed',
    ) {
    }

    public function usable(): bool
    {
        return preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $this->key) === 1 && $this->label !== '';
    }
}
