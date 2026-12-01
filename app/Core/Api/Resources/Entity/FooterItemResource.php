<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\FooterItem;

/**
 * Footer links over the REST API, gated by `admin.footer`; `parent` and `children` are omitted.
 */
final class FooterItemResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return FooterItem::class;
    }

    public function name(): string
    {
        return 'footer-items';
    }

    public function title(): string
    {
        return 'Footer Items';
    }

    public function ability(): ?string
    {
        return 'admin.footer';
    }

    public function filters(): array
    {
        return ['title', 'url', 'position'];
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
            FieldSpec::int('id')->describe('Footer item id'),
            FieldSpec::string('title')->writable()->rules('required|string'),
            FieldSpec::string('icon')->writable()->rules('nullable|string'),
            FieldSpec::string('url')->writable()->rules('nullable|string'),
            FieldSpec::bool('new_tab')->writable(),
            FieldSpec::int('position')->writable()->rules('integer'),
            FieldSpec::string('createdAt')->describe('Read-only timestamp'),
            FieldSpec::string('updatedAt')->describe('Read-only timestamp'),
        ];
    }
}
