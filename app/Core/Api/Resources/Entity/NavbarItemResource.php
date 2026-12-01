<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\NavbarItem;

/**
 * Navbar items over the REST API, gated by `admin.navigation`; `parent`, `children` and `roles` are omitted.
 */
final class NavbarItemResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return NavbarItem::class;
    }

    public function name(): string
    {
        return 'navbar-items';
    }

    public function title(): string
    {
        return 'Navbar Items';
    }

    public function ability(): ?string
    {
        return 'admin.navigation';
    }

    public function filters(): array
    {
        return ['title', 'url', 'visibility', 'position'];
    }

    public function sorts(): array
    {
        return ['id', 'position', 'title'];
    }

    public function defaultSort(): string
    {
        return 'position';
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Navbar item id'),
            FieldSpec::string('title')->writable()->rules('required|string'),
            FieldSpec::string('description')->writable()->rules('nullable|string'),
            FieldSpec::string('url')->writable()->rules('nullable|string'),
            FieldSpec::bool('new_tab')->writable(),
            FieldSpec::string('icon')->writable()->rules('nullable|string'),
            FieldSpec::int('position')->writable()->rules('integer'),
            FieldSpec::bool('visibleOnlyForGuests')->writable(),
            FieldSpec::bool('visibleOnlyForLoggedIn')->writable(),
            FieldSpec::string('visibility')->writable()->rules('in:all,desktop,mobile'),
            FieldSpec::string('createdAt')->describe('Read-only timestamp'),
            FieldSpec::string('updatedAt')->describe('Read-only timestamp'),
        ];
    }
}
