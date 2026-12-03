<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Config;

use Flute\Core\Api\Resource\AbstractConfigResource;
use Flute\Core\Api\Schema\FieldSpec;

/**
 * Allow-list for the `search` namespace. The nested `providers` map is read-only (admin form).
 */
final class SearchConfigResource extends AbstractConfigResource
{
    public function namespace(): string
    {
        return 'search';
    }

    public function title(): string
    {
        return 'Search settings';
    }

    public function ability(): ?string
    {
        return 'admin.system';
    }

    public function fields(): array
    {
        return [
            FieldSpec::bool('enabled')->writable(),
            FieldSpec::bool('only_authenticated')->writable(),
            FieldSpec::string('display_mode')
                ->writable()
                ->rules('nullable|string')
                ->describe('How search results are presented (e.g. modal)'),
            FieldSpec::int('min_length')
                ->writable()
                ->rules('nullable|integer')
                ->describe('Minimum query length before searching'),
            FieldSpec::int('limit')->writable()->rules('nullable|integer')->describe('Max number of results returned'),
            FieldSpec::array('providers')->describe('Enabled search providers — managed through the admin form'),
        ];
    }
}
