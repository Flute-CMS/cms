<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Config;

use Flute\Core\Api\Resource\AbstractConfigResource;
use Flute\Core\Api\Schema\FieldSpec;

/**
 * Allow-list for the `lang` namespace. Only the locale is writable; the language lists are read-only (admin form).
 */
final class LangConfigResource extends AbstractConfigResource
{
    public function namespace(): string
    {
        return 'lang';
    }

    public function title(): string
    {
        return 'Localization settings';
    }

    public function ability(): ?string
    {
        return 'admin.system';
    }

    public function fields(): array
    {
        return [
            FieldSpec::string('locale')->writable()->rules('required|string')->describe('Default site locale'),
            FieldSpec::array('available')->describe('Enabled locales — managed through the admin form'),
            FieldSpec::array('all')->describe('All shipped locales — managed through the admin form'),
        ];
    }
}
