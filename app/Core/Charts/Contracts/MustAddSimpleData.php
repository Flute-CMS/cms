<?php

declare(strict_types = 1);

namespace Flute\Core\Charts\Contracts;

interface MustAddSimpleData
{
    public function addData(array $data): static;
}
