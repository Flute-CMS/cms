<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Settings;

use InvalidArgumentException;

/**
 * A settings-section button that acts instead of storing a value; authorized by the section's permission.
 */
final class SettingsAction
{
    /**
     * @param string $id unique within the section, `[a-z0-9_]+`
     * @param string $label translation key or text: what the row is about
     * @param string $button translation key or text of the button
     * @param class-string $handler resolved from the container, `__invoke(PageContext): ActionResult`
     * @param string|(\Closure(): string) $help translation key or text under the label; a closure is asked only
     *                                       when the row is drawn (live numbers without a cost on every registry build)
     * @param ?string $confirm translation key or text of the question asked before the action runs
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $button,
        public readonly string $handler,
        public readonly string|\Closure $help = '',
        public readonly bool $elevated = true,
        public readonly ?string $confirm = null,
        public readonly bool $danger = false,
    ) {
        if (preg_match('/^[a-z0-9_]+$/', $id) !== 1) {
            throw new InvalidArgumentException("Settings action id [{$id}] must match [a-z0-9_]+.");
        }
    }

    public function hint(): string
    {
        return $this->help instanceof \Closure ? ( $this->help )() : $this->help;
    }
}
