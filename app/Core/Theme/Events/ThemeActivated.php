<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Events;

use Symfony\Contracts\EventDispatcher\Event;

class ThemeActivated extends Event
{
    public const NAME = 'theme.activated';

    protected string $theme;

    /** @param string|null $previous the theme the site runs until this switch */
    public function __construct(
        string $theme,
        protected ?string $previous = null,
    ) {
        $this->theme = $theme;
    }

    public function getPrevious(): ?string
    {
        return $this->previous;
    }

    public function getTheme(): string
    {
        return $this->theme;
    }
}
