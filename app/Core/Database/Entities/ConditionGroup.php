<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Relation\HasMany;
use Cycle\ORM\Entity\Behavior;

#[Entity]
#[Behavior\Hook(callable: [\Flute\Core\Listeners\RedirectsListener::class, 'forgetRules'], events: [
    Behavior\Event\Mapper\Command\OnCreate::class,
    Behavior\Event\Mapper\Command\OnUpdate::class,
    Behavior\Event\Mapper\Command\OnDelete::class,
])]
class ConditionGroup extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[HasMany(target: 'RedirectCondition', cascade: true)]
    public array $conditions = [];

    #[BelongsTo(target: 'Redirect')]
    public Redirect $redirect;

    public function addCondition(RedirectCondition $condition): void
    {
        if (!in_array($condition, $this->conditions, true)) {
            $this->conditions[] = $condition;
            $condition->setConditionGroup($this);
        }
    }
}
