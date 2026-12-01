<?php

declare(strict_types = 1);

namespace Flute\Core\Charts\Traits;

trait SimpleChartDataAggregator
{
    public function addData(array $data): static
    {
        $this->dataset = json_encode(array_values($data), JSON_THROW_ON_ERROR);

        return $this;
    }
}
