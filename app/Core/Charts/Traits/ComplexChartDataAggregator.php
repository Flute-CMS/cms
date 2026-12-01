<?php

declare(strict_types = 1);

namespace Flute\Core\Charts\Traits;

trait ComplexChartDataAggregator
{
    public function addData(string $name, array $data): static
    {
        $dataset = json_decode($this->dataset, true);
        if (!is_array($dataset) || !array_is_list($dataset)) {
            $dataset = [];
        }

        $dataset[] = [
            'name' => $name,
            'data' => $data,
        ];

        $this->dataset = json_encode($dataset, JSON_THROW_ON_ERROR);

        return $this;
    }
}
