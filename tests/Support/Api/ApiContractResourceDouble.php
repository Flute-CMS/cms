<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Api;

use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;

/**
 * Real serialize/query code paths run against a double entity.
 */
class ApiContractResourceDouble extends AbstractEntityResource
{
    public function entity(): string
    {
        return ApiContractQueryDouble::class;
    }

    public function select()
    {
        return ApiContractQueryDouble::query();
    }

    public function name(): string
    {
        return 'contract_things';
    }

    public function title(): string
    {
        return 'Contract Things';
    }

    /** @return list<FieldSpec> */
    public function fields(): array
    {
        return [
            FieldSpec::int('id'),
            FieldSpec::string('name')->writable(),
            FieldSpec::string('secret')->sensitive(),
            FieldSpec::string('hidden_note')->hidden(),
        ];
    }

    /** @return list<string> */
    public function filters(): array
    {
        return ['name'];
    }

    /** @return list<string> */
    public function sorts(): array
    {
        return ['id', 'name'];
    }
}
