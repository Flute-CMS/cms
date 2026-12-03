<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;

/**
 * Pivot linking a Server to a ServerGroup, queried directly so cluster-ban enforcement stays a simple id lookup.
 */
#[Entity(table: 'server_group_members')]
#[Table(indexes: [
    new Index(columns: ['server_group_id', 'server_id'], unique: true),
    new Index(columns: ['server_id']),
])]
class ServerGroupMember extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $server_group_id;

    #[Column(type: 'integer')]
    public int $server_id;
}
