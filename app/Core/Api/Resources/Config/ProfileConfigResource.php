<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Config;

use Flute\Core\Api\Resource\AbstractConfigResource;
use Flute\Core\Api\Schema\FieldSpec;

/**
 * Allow-list for the `profile` namespace: upload limits and defaults; all keys are plain scalars.
 */
final class ProfileConfigResource extends AbstractConfigResource
{
    public function namespace(): string
    {
        return 'profile';
    }

    public function title(): string
    {
        return 'Profile settings';
    }

    public function ability(): ?string
    {
        return 'admin.system';
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('max_banner_size')
                ->writable()
                ->rules('nullable|integer')
                ->describe('Max banner upload size in MB'),
            FieldSpec::int('max_avatar_size')
                ->writable()
                ->rules('nullable|integer')
                ->describe('Max avatar upload size in MB'),
            FieldSpec::bool('change_uri')->writable(),
            FieldSpec::string('default_avatar')->writable()->rules('nullable|string')->describe('Default avatar path'),
            FieldSpec::string('default_banner')->writable()->rules('nullable|string')->describe('Default banner path'),
        ];
    }
}
