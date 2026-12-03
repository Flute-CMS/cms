<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Recipe;

interface BlockPresetSource
{
    public function presetValues(array $entry): array;
}
