<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Config;

use Flute\Core\Api\Resource\AbstractConfigResource;
use Flute\Core\Api\Schema\FieldSpec;

/**
 * Allow-list for the `assets` namespace: build switches and byte thresholds, all writable scalars.
 */
final class AssetsConfigResource extends AbstractConfigResource
{
    public function namespace(): string
    {
        return 'assets';
    }

    public function title(): string
    {
        return 'Asset build settings';
    }

    public function ability(): ?string
    {
        return 'admin.system';
    }

    public function fields(): array
    {
        return [
            FieldSpec::bool('minify')->writable(),
            FieldSpec::bool('autoprefix')->writable(),
            FieldSpec::bool('bundle')->writable(),
            FieldSpec::int('bundle_chunk_max_bytes')->writable()->rules('nullable|integer'),
            FieldSpec::int('remote_asset_timeout')->writable()->rules('nullable|integer'),
        ];
    }
}
