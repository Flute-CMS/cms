<?php

declare(strict_types = 1);

namespace Flute\Core\Traits;

use Flute\Core\Template\Template;

trait ThemeTrait
{
    protected string $theme = 'standard';

    protected Template $templateService;

    public function setTheme(string $theme): self
    {
        $this->theme = $theme;
        $this->bind('theme', $theme);

        return $this;
    }

    public function getTheme(): string
    {
        return $this->theme;
    }
}
