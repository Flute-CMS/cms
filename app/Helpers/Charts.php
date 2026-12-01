<?php

use DI\DependencyException;
use DI\NotFoundException;
use Flute\Core\Charts\FluteChart;

if (!function_exists('chart')) {
    /**
     * @throws DependencyException
     * @throws NotFoundException
     */
    function chart(): FluteChart
    {
        return app(FluteChart::class);
    }
}
