<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior;

/**
 * One immutable Studio site version: every publish and every checkpoint of the draft.
 */
#[Entity(table: 'site_versions')]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class SiteVersion extends ActiveRecord
{
    public const PUBLISH = 'publish';

    public const ROLLBACK = 'rollback';

    public const CHECKPOINT = 'checkpoint';

    /** Taken by the editor itself (before Flute AI acts on its own, before a restore). */
    public const AUTO = 'auto';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'integer', nullable: true)]
    public ?int $userId = null;

    #[Column(type: 'string', size: 255, default: '')]
    public string $note = '';

    /** `publish`, `rollback`, `checkpoint` or `auto`. */
    #[Column(type: 'string', size: 16, default: self::PUBLISH)]
    public string $kind = self::PUBLISH;

    /** An editor's name for it; a named version is never trimmed. */
    #[Column(type: 'string', size: 120, nullable: true)]
    public ?string $name = null;

    /** JSON `{layers, docs, pages, changed, summary}`. */
    #[Column(type: 'longText')]
    public string $snapshot = '';

    /** JSON list of the layers this version moved, read by the versions list without the snapshot; null on older rows. */
    #[Column(type: 'text', nullable: true)]
    public ?string $changed = null;

    /** JSON change summary for the versions list; null on older rows. */
    #[Column(type: 'longText', nullable: true)]
    public ?string $summary = null;
}
