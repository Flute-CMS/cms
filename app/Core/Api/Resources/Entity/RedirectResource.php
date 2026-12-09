<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\Redirect;

/**
 * Redirect rules over the REST API, gated by `admin.redirects`; `conditionGroups` is omitted.
 */
final class RedirectResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return Redirect::class;
    }

    public function name(): string
    {
        return 'redirects';
    }

    public function title(): string
    {
        return 'Redirects';
    }

    public function ability(): ?string
    {
        return 'admin.redirects';
    }

    public function filters(): array
    {
        return ['fromUrl', 'toUrl'];
    }

    public function sorts(): array
    {
        return ['id'];
    }

    public function defaultSort(): string
    {
        return 'id';
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Redirect id'),
            FieldSpec::string('fromUrl')->writable()->rules('required|string'),
            FieldSpec::string('toUrl')->writable()->rules('required|string|regex:~^(https?:)?/~i'),
        ];
    }
}
