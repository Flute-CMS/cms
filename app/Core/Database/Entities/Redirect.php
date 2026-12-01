<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\HasMany;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['from_url']),
])]
// Every write through the ORM (admin, REST API, import) drops the cached rule set.
#[Behavior\Hook(callable: [\Flute\Core\Listeners\RedirectsListener::class, 'forgetRules'], events: [
    Behavior\Event\Mapper\Command\OnCreate::class,
    Behavior\Event\Mapper\Command\OnUpdate::class,
    Behavior\Event\Mapper\Command\OnDelete::class,
])]
class Redirect extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $fromUrl;

    #[Column(type: 'string')]
    public string $toUrl;

    /** 301 permanent or 302 temporary. */
    #[Column(type: 'integer', default: 302)]
    public int $statusCode = 302;

    #[HasMany(target: 'ConditionGroup', cascade: true)]
    public array $conditionGroups = [];

    public function __construct(string $fromUrl, string $toUrl)
    {
        $this->fromUrl = $fromUrl;
        $this->toUrl = $toUrl;
    }

    public function addConditionGroup(ConditionGroup $conditionGroup): void
    {
        if (!in_array($conditionGroup, $this->conditionGroups, true)) {
            $this->conditionGroups[] = $conditionGroup;
            $conditionGroup->redirect = $this;
        }
    }

    public function removeConditions(): void
    {
        $this->conditionGroups = [];
    }
}
