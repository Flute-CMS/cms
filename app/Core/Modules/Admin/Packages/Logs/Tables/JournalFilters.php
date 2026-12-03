<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Tables;

use Flute\Admin\Packages\Logs\Support\JournalPresenter;
use Flute\Admin\UI\Support\RemoteSelect;
use Flute\Admin\UI\Table\Filter;
use Flute\Core\Journal\Sources\AuditLogJournalSource;

/**
 * Journal toolbar filters. `source` is not here — it is the tab strip above the
 * table; these narrow the rows inside the active source.
 */
final class JournalFilters
{
    /**
     * @param  array<int, string>    $actors id => name, from the journal itself
     * @param  bool                  $events the event-kind filter (the audit view shows every event)
     * @param  bool                  $audit  the feed of admin actions: only it knows event kinds and sections
     * @return list<Filter>
     */
    public static function filters(array $actors = [], bool $events = true, bool $audit = true): array
    {
        // Registry picker (searchable, lazy, with avatars) when the viewer may read users; the flat list is the fallback.
        $filters = [];

        if (RemoteSelect::isAvailable('users')) {
            $filters[] = Filter::make('actor', __('admin-journal.filters.actor'))
                ->remote('users')
                ->emptyLabel('admin-journal.filters.all_actors');
        } elseif ($actors !== []) {
            $filters[] = Filter::choices(
                'actor',
                __('admin-journal.filters.actor'),
                $actors,
                'admin-journal.filters.all_actors',
            );
        }

        if ($events && $audit) {
            $kinds = [];
            foreach (array_keys(AuditLogJournalSource::EVENT_KINDS) as $kind) {
                $kinds[$kind] = (string) __('admin-journal.filters.events.' . $kind);
            }
            $kinds[AuditLogJournalSource::EVENT_ALL] = (string) __('admin-journal.filters.events.all');

            $filters[] = Filter::choices(
                'event',
                __('admin-journal.filters.event'),
                $kinds,
                'admin-journal.filters.events.default',
            );
        }

        if ($audit) {
            $filters[] = Filter::choices(
                'entity',
                __('admin-journal.filters.section'),
                JournalPresenter::entityOptions(),
                'admin-journal.filters.all_sections',
            );
        }

        return array_merge($filters, [
            Filter::choices(
                'period',
                __('admin-journal.filters.period'),
                [
                    'today' => (string) __('admin-journal.filters.today'),
                    '7d' => (string) __('admin-journal.filters.last_7d'),
                    '30d' => (string) __('admin-journal.filters.last_30d'),
                ],
                'admin-journal.filters.all_time',
            ),
        ]);
    }
}
