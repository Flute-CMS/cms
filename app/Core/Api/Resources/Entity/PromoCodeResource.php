<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\PromoCode;

/**
 * Promo codes over the REST API, gated by `admin.system`; usage counts on PromoCodeUsage are not projected.
 */
final class PromoCodeResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return PromoCode::class;
    }

    public function name(): string
    {
        return 'promocodes';
    }

    public function title(): string
    {
        return 'Promo Codes';
    }

    public function ability(): ?string
    {
        return 'admin.system';
    }

    public function filters(): array
    {
        return ['code', 'type'];
    }

    public function sorts(): array
    {
        return ['id', 'code', 'expires_at'];
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Promo code id'),
            FieldSpec::string('code')->writable()->rules('required|string|regex:/^[A-Za-z0-9_-]+$/'),
            FieldSpec::int('max_usages')->writable()->rules('nullable|integer'),
            FieldSpec::int('max_uses_per_user')->writable()->rules('nullable|integer'),
            FieldSpec::string('type')->writable()->rules('required|string'),
            FieldSpec::float('value')->writable()->rules('required|numeric'),
            FieldSpec::float('minimum_amount')->writable()->rules('nullable|numeric'),
            FieldSpec::string('expires_at')->writable()->rules('nullable|string'),
            FieldSpec::string('createdAt')->describe('Read-only timestamp'),
            FieldSpec::string('updatedAt')->describe('Read-only timestamp'),
        ];
    }
}
