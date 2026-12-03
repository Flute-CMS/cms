<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Config;

use Flute\Core\Api\Resource\AbstractConfigResource;
use Flute\Core\Api\Schema\FieldSpec;

/**
 * Allow-list for the `lk` namespace. All keys are plain scalars; there are no secrets here.
 */
final class LkConfigResource extends AbstractConfigResource
{
    public function namespace(): string
    {
        return 'lk';
    }

    public function title(): string
    {
        return 'Personal cabinet settings';
    }

    public function ability(): ?string
    {
        return 'admin.system';
    }

    public function fields(): array
    {
        return [
            FieldSpec::string('currency_view')
                ->writable()
                ->rules('nullable|string')
                ->describe('Currency label shown in the cabinet'),
            FieldSpec::bool('only_modal')->writable(),
            FieldSpec::bool('step_mode')->writable(),
            FieldSpec::bool('oferta_view')->writable(),
            FieldSpec::string('oferta_url')
                ->writable()
                ->rules('nullable|string')
                ->describe('Public offer agreement URL'),
            FieldSpec::bool('pay_in_new_window')->writable(),
            FieldSpec::bool('guest_topup')->writable(),
            FieldSpec::int('max_single_amount')
                ->writable()
                ->rules('nullable|integer')
                ->describe('Max amount allowed in a single top-up'),
            FieldSpec::bool('allow_legacy_payment_callback_lookup')->writable()->elevated(),
            FieldSpec::bool('allow_unsigned_amount_fallback')->writable()->elevated(),
        ];
    }
}
