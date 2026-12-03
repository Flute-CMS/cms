<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Config;

use Flute\Core\Api\Resource\AbstractConfigResource;
use Flute\Core\Api\Schema\FieldSpec;

/**
 * Allow-list for the `mail` namespace. The SMTP credential pair is sensitive: masked on read, never writable.
 */
final class MailConfigResource extends AbstractConfigResource
{
    public function namespace(): string
    {
        return 'mail';
    }

    public function title(): string
    {
        return 'Mail settings';
    }

    public function ability(): ?string
    {
        return 'admin.system';
    }

    public function fields(): array
    {
        return [
            FieldSpec::bool('smtp')->writable()->elevated(),
            FieldSpec::string('host')->writable()->elevated()->rules('nullable|string'),
            FieldSpec::string('port')->writable()->elevated()->rules('nullable|string'),
            FieldSpec::string('from')->writable()->rules('nullable|string'),
            FieldSpec::string('username')->sensitive()->describe('SMTP username — credential/PII'),
            FieldSpec::string('password')->sensitive()->describe('SMTP password'),
            FieldSpec::string('secure')->writable()->elevated()->rules('nullable|string'),
            FieldSpec::string('auth_mode')->writable()->elevated()->rules('nullable|string'),
        ];
    }
}
