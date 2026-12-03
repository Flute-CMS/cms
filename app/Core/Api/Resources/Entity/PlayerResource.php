<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\Player;

/**
 * Game players, read-only: records are managed by the game-sync layer, never a direct API write.
 */
final class PlayerResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return Player::class;
    }

    public function name(): string
    {
        return 'players';
    }

    public function title(): string
    {
        return 'Players';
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
        return ['name'];
    }

    public function sorts(): array
    {
        return ['id', 'name', 'lastSeenAt'];
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Player id'),
            FieldSpec::string('name'),
            FieldSpec::string('createdAt'),
            FieldSpec::string('lastSeenAt')->describe('Last time the player was seen'),
        ];
    }
}
