<?php

declare(strict_types = 1);

namespace Flute\Core\Charts;

use Flute\Core\Charts\Contracts\MustAddComplexData;
use Flute\Core\Charts\Traits\ComplexChartDataAggregator;

class HorizontalBar extends FluteChart implements MustAddComplexData
{
    use ComplexChartDataAggregator;

    public function __construct()
    {
        parent::__construct();
        $this->type = 'bar';
        $this->horizontal = json_encode(['horizontal' => true], JSON_THROW_ON_ERROR);
    }

    public function addBar(string $name, array $data): HorizontalBar
    {
        return $this->addData($name, $data);
    }
}
