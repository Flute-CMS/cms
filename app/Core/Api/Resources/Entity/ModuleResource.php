<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\Module;

/**
 * Installed modules, read-only: module state moves through the installer, never a direct API write.
 */
final class ModuleResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return Module::class;
    }

    public function name(): string
    {
        return 'modules';
    }

    public function title(): string
    {
        return 'Modules';
    }

    public function ability(): ?string
    {
        return 'admin.system';
    }

    public function allowsUpdate(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return ['key', 'name', 'status'];
    }

    public function sorts(): array
    {
        return ['id', 'key', 'name', 'status'];
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Module id'),
            FieldSpec::string('key')->describe('Unique module key'),
            FieldSpec::string('name'),
            FieldSpec::string('description'),
            FieldSpec::string('installedVersion'),
            FieldSpec::string('status')->describe('active | disabled | notinstalled'),
            FieldSpec::string('createdAt'),
            FieldSpec::string('updatedAt'),
        ];
    }

    public function serialize(ActiveRecord $entity): array
    {
        $row = parent::serialize($entity);
        if (is_string($row['description'] ?? null)) {
            // A manifest may name its description by a phrase key; the row keeps what the manifest said.
            $row['description'] = (string) __($row['description']);
        }

        return $row;
    }
}
