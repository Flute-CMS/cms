<?php

declare(strict_types = 1);

namespace Flute\Core\Journal\Contracts;

use Flute\Core\Journal\Values\JournalPage;
use Flute\Core\Journal\Values\JournalQuery;

/**
 * A feed of admin Journal entries; the core aggregates every provider registered under SurfaceKeys::ADMIN_JOURNAL.
 *
 * A source with its own store (not audit_logs) is listed here; one that already writes audit_logs must not add one, or it is counted twice.
 */
interface JournalSourceProvider
{
    /** Stable source id used as the source filter value (e.g. 'audit', 'errors'). */
    public function source(): string;

    /** i18n key for the source filter label. */
    public function label(): string;

    /** One filtered, paginated page of this source's entries. */
    public function page(JournalQuery $query): JournalPage;
}
