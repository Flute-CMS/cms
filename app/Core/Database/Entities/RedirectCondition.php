<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\ORM\Entity\Behavior;

#[Entity]
#[Behavior\Hook(callable: [\Flute\Core\Listeners\RedirectsListener::class, 'forgetRules'], events: [
    Behavior\Event\Mapper\Command\OnCreate::class,
    Behavior\Event\Mapper\Command\OnUpdate::class,
    Behavior\Event\Mapper\Command\OnDelete::class,
])]
class RedirectCondition extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $type;

    #[Column(type: 'string')]
    public string $operator;

    #[Column(type: 'string')]
    public string $value;

    #[BelongsTo(target: 'ConditionGroup')]
    public ConditionGroup $conditionGroup;

    public function __construct(string $type, string $value, string $operator)
    {
        $this->type = $type;
        $this->value = $value;
        $this->operator = $operator;
    }

    public function setConditionGroup(ConditionGroup $conditionGroup): void
    {
        $this->conditionGroup = $conditionGroup;
    }
}
