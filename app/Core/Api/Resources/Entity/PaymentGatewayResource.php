<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\PaymentGateway;

/**
 * Payment gateways over the REST API, gated by `admin.payments`; encrypted PSP credentials are never exposed.
 */
final class PaymentGatewayResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return PaymentGateway::class;
    }

    public function name(): string
    {
        return 'payment-gateways';
    }

    public function title(): string
    {
        return 'Payment gateways';
    }

    public function ability(): ?string
    {
        return 'admin.payments';
    }

    public function filters(): array
    {
        return ['name', 'adapter', 'enabled'];
    }

    public function sorts(): array
    {
        return ['id', 'name'];
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Gateway id'),
            FieldSpec::string('name')->writable()->rules('required|string'),
            FieldSpec::string('image')->writable()->rules('nullable|string'),
            FieldSpec::string('description')->writable()->rules('nullable|string'),
            FieldSpec::float('fee')->writable()->rules('nullable|numeric'),
            FieldSpec::float('bonus')->writable()->rules('nullable|numeric'),
            FieldSpec::float('minimumAmount')->writable()->rules('nullable|numeric'),
            FieldSpec::string('adapter')->describe('Read-only: immutable driver identifier'),
            FieldSpec::bool('enabled')->writable(),
            FieldSpec::string('additional')->sensitive()->describe('Encrypted PSP credentials — not exposed via API'),
        ];
    }
}
