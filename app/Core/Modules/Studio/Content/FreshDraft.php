<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\SectionZone;
use Flute\Core\Modules\Sections\Services\PublishedDocuments;

/**
 * A long AI run keeps the page it loaded at start in the ORM heap; while the admin edits, every CAS write fails as stale.
 * Studio tools drop the cached page and zone rows before they read. Other entities of the run stay untouched.
 */
final class FreshDraft
{
    /** @mago-ignore analysis:invalid-method-access,invalid-iterator,mixed-assignment,mixed-method-access — Cycle is vendor, outside the analysed sources */
    public static function forget(): void
    {
        try {
            PublishedDocuments::forgetZones();
            $heap = orm()->getHeap();
            $stale = [];

            foreach ($heap instanceof \Traversable ? $heap : [] as $entity) {
                if ($entity instanceof SectionPage || $entity instanceof SectionZone) {
                    $stale[] = $entity;
                }
            }

            foreach ($stale as $entity) {
                $heap->detach($entity);
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — no ORM (unit context): nothing is cached either
        }
    }
}
