<?php

declare(strict_types = 1);

namespace Flute\Core\Charts\Contracts;

interface MustAddComplexData
{
    public function addData(string $name, array $data): static;
}
