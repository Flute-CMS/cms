<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\Page;

/**
 * Static pages over the REST API, gated by `admin.pages`; `blocks` and `permissions` are omitted.
 */
final class PageResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return Page::class;
    }

    public function name(): string
    {
        return 'pages';
    }

    public function title(): string
    {
        return 'Pages';
    }

    public function ability(): ?string
    {
        return 'admin.pages';
    }

    public function filters(): array
    {
        return ['route', 'title', 'visibleOnlyForGuests', 'visibleOnlyForLoggedIn'];
    }

    public function sorts(): array
    {
        return ['id', 'route', 'title'];
    }

    public function defaultSort(): string
    {
        return 'id';
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Page id'),
            FieldSpec::string('route')->writable()->rules('required|string'),
            FieldSpec::string('title')->writable()->rules('required|string'),
            FieldSpec::string('description')->writable()->rules('nullable|string'),
            FieldSpec::string('keywords')->writable()->rules('nullable|string'),
            FieldSpec::string('robots')->writable()->rules('nullable|string'),
            FieldSpec::string('og_image')->writable()->rules('nullable|string'),
            FieldSpec::bool('visibleOnlyForGuests')->writable(),
            FieldSpec::bool('visibleOnlyForLoggedIn')->writable(),
            FieldSpec::string('createdAt')->describe('Read-only timestamp'),
            FieldSpec::string('updatedAt')->describe('Read-only timestamp'),
        ];
    }
}
