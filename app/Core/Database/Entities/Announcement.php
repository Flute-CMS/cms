<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;

/**
 * A site announcement: a top bar or pop-up shown on a schedule to an audience on chosen pages.
 * Texts are plain strings or JSON locale maps (read with transValue()).
 */
#[Entity(table: 'announcements')]
#[Table(indexes: [
    new Index(columns: ['status', 'ends_at']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Announcement extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'enum(bar,popup)', default: 'bar')]
    public string $type = 'bar';

    #[Column(type: 'enum(draft,published)', default: 'draft')]
    public string $status = 'draft';

    #[Column(type: 'text', nullable: true)]
    public ?string $title = null;

    #[Column(type: 'text')]
    public string $text = '';

    /** Text shown instead once the countdown reaches zero; null = the announcement hides. */
    #[Column(type: 'text', nullable: true)]
    public ?string $afterText = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $buttonLabel = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $buttonUrl = null;

    #[Column(type: 'enum(primary,secondary,link)', default: 'primary')]
    public string $buttonStyle = 'primary';

    #[Column(type: 'boolean', default: false)]
    public bool $buttonNewTab = false;

    #[Column(type: 'string', nullable: true)]
    public ?string $buttonIcon = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $secondaryButtonLabel = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $secondaryButtonUrl = null;

    #[Column(type: 'enum(primary,secondary,link)', default: 'secondary')]
    public string $secondaryButtonStyle = 'secondary';

    #[Column(type: 'boolean', default: false)]
    public bool $secondaryButtonNewTab = false;

    #[Column(type: 'string', nullable: true)]
    public ?string $secondaryButtonIcon = null;

    /** Where a click on the whole announcement leads; only while it shows no button. */
    #[Column(type: 'string', nullable: true)]
    public ?string $url = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $icon = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $image = null;

    #[Column(type: 'enum(neutral,accent,warning,success)', default: 'neutral')]
    public string $style = 'neutral';

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $countdownAt = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $startsAt = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $endsAt = null;

    #[Column(type: 'enum(all,guests,users,roles)', default: 'all')]
    public string $audience = 'all';

    /** @var list<int>|null role ids when audience = roles */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $roles = null;

    #[Column(type: 'enum(all,only,except)', default: 'all')]
    public string $pagesMode = 'all';

    /** One path pattern per line: `/`, `/shop`, `/news/*`. */
    #[Column(type: 'text', nullable: true)]
    public ?string $pages = null;

    #[Column(type: 'boolean', default: true)]
    public bool $dismissible = true;

    #[Column(type: 'enum(browser,user)', default: 'browser')]
    public string $dismissScope = 'browser';

    #[Column(type: 'integer', default: 0)]
    public int $priority = 0;

    #[Column(type: 'enum(load,delay,exit)', default: 'load')]
    public string $popupTrigger = 'load';

    #[Column(type: 'integer', default: 5)]
    public int $popupDelay = 5;

    #[Column(type: 'enum(once,session,always)', default: 'once')]
    public string $frequency = 'once';

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;
}
