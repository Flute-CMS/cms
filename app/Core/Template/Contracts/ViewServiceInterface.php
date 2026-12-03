<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Contracts;

use Illuminate\View\View;

interface ViewServiceInterface
{
    public function render(string $template, array $context = [], array $mergeData = []): View;

    /**
     * @param string $name The name of the variable.
     * @param mixed $value The value of the variable.
     */
    public function addGlobal(string $name, $value): void;
}
