<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home\Setup;

use Closure;

/**
 * One row of the setup checklist. `done` is a probe over real data, never a manual tick.
 * `href` is an admin path, or `surface:<id>` to open that surface as a modal.
 */
final readonly class SetupStep
{
    /**
     * @param Closure():bool $done
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $description,
        public string $href,
        public string $permission,
        public Closure $done,
        public int $minutes = 2,
        public int $order = 100,
        public string $icon = 'sl.linear.check-circle',
        public ?string $docs = null,
    ) {
    }

    public function isDone(): bool
    {
        try {
            return (bool) ( $this->done )();
        } catch (\Throwable) {
            return false;
        }
    }
}
