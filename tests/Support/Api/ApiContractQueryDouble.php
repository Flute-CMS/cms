<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Api;

/**
 * Stands in for the entity ResourceQuery calls ::query() on; kept apart because ActiveRecord::query() cannot return a double.
 */
final class ApiContractQueryDouble
{
    public static ?ApiContractSelectDouble $select = null;

    public static function query(): ApiContractSelectDouble
    {
        return self::$select ??= new ApiContractSelectDouble();
    }
}
