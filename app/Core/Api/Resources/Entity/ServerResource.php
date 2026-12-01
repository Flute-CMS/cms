<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\Server;

/**
 * Game servers over the REST API, gated by `admin.servers`; `rcon` is never exposed, `additional` is admin-form only.
 */
final class ServerResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return Server::class;
    }

    public function name(): string
    {
        return 'servers';
    }

    public function title(): string
    {
        return 'Servers';
    }

    public function ability(): ?string
    {
        return 'admin.servers';
    }

    public function filters(): array
    {
        return ['name', 'mod', 'enabled'];
    }

    public function sorts(): array
    {
        return ['id', 'name'];
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Server id'),
            FieldSpec::string('name')->writable()->rules('required|string'),
            FieldSpec::string('ip')->writable()->rules('required|string')->describe('Connection host'),
            FieldSpec::int('port')->writable()->rules('required|integer'),
            FieldSpec::string('mod')->writable()->rules('required|string'),
            FieldSpec::string('rcon')->sensitive()->describe('RCON password — credential, not exposed via API'),
            FieldSpec::string('display_ip')->writable()->rules('nullable|string'),
            FieldSpec::int('panel_connection_id')->describe('Read-only: bound to an imported panel connection'),
            FieldSpec::string('panel_identifier')->describe('Read-only: identifier from the imported panel'),
            FieldSpec::string('ranks')->writable()->rules('nullable|string'),
            FieldSpec::bool('ranks_premier')->writable(),
            FieldSpec::string('ranks_format')->writable()->rules('nullable|string'),
            FieldSpec::array('proxies')->describe(
                'Read-only: spare connect addresses players may use instead of the primary one (address, label, countries, check); managed in the admin server form',
            ),
            FieldSpec::array('additional')->hidden()->describe('Internal settings blob — never exposed via API'),
            FieldSpec::bool('enabled')->writable(),
        ];
    }
}
