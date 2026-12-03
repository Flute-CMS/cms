<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\StaffPeriodRow;

/** Rows of periods, read only and only for keys allowed to see every admin's numbers. */
final class RowResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return StaffPeriodRow::class;
    }

    public function name(): string
    {
        return 'staff-kpi-rows';
    }

    public function title(): string
    {
        return 'Staff performance: rows of periods';
    }

    public function readAbility(): string
    {
        return KpiPolicy::VIEW;
    }

    public function allowsCreate(): bool
    {
        return false;
    }

    public function allowsUpdate(): bool
    {
        return false;
    }

    public function allowsDelete(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return ['periodId', 'userId', 'playerId'];
    }

    public function sorts(): array
    {
        return ['id', 'periodId'];
    }

    public function defaultSort(): string
    {
        return '-id';
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id'),
            FieldSpec::int('periodId'),
            FieldSpec::int('userId'),
            FieldSpec::int('playerId'),
            FieldSpec::string('groupKey'),
            FieldSpec::array('values'),
            FieldSpec::bool('normMet'),
            FieldSpec::string('reward'),
            FieldSpec::bool('warn'),
            FieldSpec::string('decision'),
        ];
    }

    public function serialize(ActiveRecord $entity): array
    {
        /** @var StaffPeriodRow $entity */
        return [
            'id' => $entity->id,
            'periodId' => $entity->periodId,
            'userId' => $entity->userId,
            'playerId' => $entity->playerId,
            'groupKey' => $entity->groupKey,
            'values' => $entity->values,
            'normMet' => $entity->normMet,
            'reward' => $entity->reward,
            'warn' => $entity->warn,
            'decision' => $entity->decision,
        ];
    }
}
