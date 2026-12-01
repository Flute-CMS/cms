<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Studio\Skeleton\SkeletonHealth;

/**
 * Version rows in the editor's words: a title, when and who, one line of what changed, and the first publish is the live one.
 */
final class VersionRows
{
    /**
     * @param list<array{id: int, createdAt: string, userId: ?int, note: string, kind: string, name: string, layers: list<string>, summary: array}> $versions
     * @return list<array{id: int, kind: string, title: string, named: bool, live: bool, at: string, author: string, meta: string, brief: string, changes: string}>
     */
    public static function of(array $versions): array
    {
        $authors = self::authors(array_values(array_filter(array_map(
            static fn(array $version): ?int => $version['userId'],
            $versions,
        ))));
        $live = null;
        $rows = [];

        foreach ($versions as $version) {
            $published = in_array($version['kind'], [SiteVersion::PUBLISH, SiteVersion::ROLLBACK], true);
            $isLive = $published && $live === null;
            $live ??= $published ? $version['id'] : null;

            $rows[] = [
                'id' => $version['id'],
                'kind' => $version['kind'],
                'title' => $version['name'] !== '' ? $version['name'] : self::title($version['kind'], $version['note']),
                'named' => $version['name'] !== '',
                'live' => $isLive,
                'at' => self::iso($version['createdAt']),
                'author' => $authors[$version['userId'] ?? 0] ?? '',
                'meta' => implode(' · ', array_filter([
                    self::when($version['createdAt']),
                    $authors[$version['userId'] ?? 0] ?? '',
                ])),
                'brief' => self::brief($version['summary']),
                'changes' => self::changes($version['summary']),
            ];
        }

        return $rows;
    }

    /**
     * Rows of the site publish history (`studio.site/history`): the newest is current.
     *
     * @param list<array{id: int, createdAt: string, userId: ?int, note: string, layers: list<string>}> $history
     * @return list<array{id: int, current: bool, when: string, title: string, layers: string, author: string}>
     */
    public static function history(array $history): array
    {
        $rows = [];
        $authors = self::authors(array_values(array_filter(array_map(
            static fn(array $version): ?int => $version['userId'],
            $history,
        ))));

        foreach ($history as $index => $version) {
            $rollback = str_starts_with($version['note'], 'rollback:') ? substr($version['note'], 9) : '';

            $rows[] = [
                'id' => $version['id'],
                'current' => $index === 0,
                'when' => self::when($version['createdAt']),
                'title' => match (true) {
                    $version['note'] === SkeletonHealth::NOTE => __('studio.site.history.skeleton_health'),
                    $rollback === '' => __('studio.site.history.publish'),
                    default => __('studio.site.history.rollback', ['id' => $rollback]),
                },
                'layers' => implode(', ', array_map(static fn(string $layer): string => __('studio.site.layers.'
                . $layer), $version['layers'])),
                'author' => $authors[$version['userId'] ?? 0] ?? __('studio.history_meta.unknown_author'),
            ];
        }

        return $rows;
    }

    /**
     * Publisher names in one query; a deleted user simply has no entry.
     *
     * @param list<int> $ids
     * @return array<int, string>
     * @mago-ignore analysis:non-existent-class,no-value,mixed-assignment
     */
    public static function authors(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach (User::query()
            ->where('id', 'IN', new Parameter(array_values(array_unique($ids))))
            ->fetchAll() as $user) {
            if ($user instanceof User) {
                $names[$user->id] = $user->name !== '' ? $user->name : $user->login ?? '#' . $user->id;
            }
        }

        return $names;
    }

    public static function title(string $kind, string $note): string
    {
        $about = (int) ( explode(':', $note, 2)[1] ?? 0 );

        return match (true) {
            $note === SkeletonHealth::NOTE => __('studio.site.history.skeleton_health'),
            $kind === SiteVersion::ROLLBACK || str_starts_with($note, 'rollback:')
                => __('studio-versions.kind.rollback', ['id' => $about]),
            $kind === SiteVersion::AUTO && str_starts_with($note, 'restore:')
                => __('studio-versions.kind.before_restore', ['id' => $about]),
            $kind === SiteVersion::AUTO => __('studio-versions.kind.before_ai'),
            $kind === SiteVersion::CHECKPOINT => __('studio-versions.kind.checkpoint'),
            default => __('studio-versions.kind.publish'),
        };
    }

    /**
     * "Theme: 3 changes · Home: 2 blocks", or why there is nothing to say.
     *
     * @mago-ignore analysis:mixed-assignment — the stored summary is untyped JSON, narrowed below
     */
    public static function changes(array $summary): string
    {
        if (( $summary['first'] ?? false ) === true) {
            return __('studio-versions.changes.first');
        }

        $parts = [];

        foreach (is_array($summary['layers'] ?? null) ? $summary['layers'] : [] as $layer => $count) {
            $parts[] =
                __('studio.site.layers.' . $layer) . ': ' . trans_choice('studio-versions.changes.count', (int) $count);
        }

        foreach (is_array($summary['pages'] ?? null) ? $summary['pages'] : [] as $page) {
            if (!is_array($page)) {
                continue;
            }

            $name = (string) ( $page['name'] ?? '' );
            $parts[] = match ($page['state'] ?? '') {
                'added' => __('studio-versions.changes.page_added', ['name' => $name]),
                'removed' => __('studio-versions.changes.page_removed', ['name' => $name]),
                default => $name
                    . ': '
                    . trans_choice('studio-versions.changes.blocks', (int) ( $page['blocks'] ?? 0 )),
            };
        }

        if ($parts === []) {
            return $summary === [] ? '' : __('studio-versions.changes.none');
        }

        return implode(' · ', $parts);
    }

    /**
     * What changed in one short line: the site-wide parts by name, the pages by count.
     *
     * @mago-ignore analysis:mixed-assignment — the stored summary is untyped JSON, narrowed below
     */
    public static function brief(array $summary): string
    {
        if (( $summary['first'] ?? false ) === true) {
            return __('studio-versions.changes.first');
        }

        $parts = array_map(static fn(int|string $layer): string => __('studio.site.layers.'
        . $layer), array_keys(is_array($summary['layers'] ?? null) ? $summary['layers'] : []));
        $pages = is_array($summary['pages'] ?? null) ? count($summary['pages']) : 0;

        if ($pages > 0) {
            $parts[] = trans_choice('studio-versions.changes.pages', $pages);
        }

        if ($parts === []) {
            return $summary === [] ? '' : __('studio-versions.changes.none');
        }

        return implode(', ', $parts);
    }

    /** UTC ISO stamp for the browser to show in the viewer's own time zone. */
    public static function iso(string $stamp): string
    {
        try {
            return ( new \DateTimeImmutable($stamp, new \DateTimeZone('UTC')) )->format('Y-m-d\TH:i:s\Z');
        } catch (\Exception) {
            return '';
        }
    }

    /** A stamp as plain DBAL reads it — the database keeps UTC — on the site's clock. */
    public static function when(string $stamp): string
    {
        try {
            return (new \DateTimeImmutable($stamp, new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
                ->format('d.m.Y H:i');
        } catch (\Exception) {
            return $stamp;
        }
    }
}
