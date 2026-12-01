<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Announcements\Support;

use DateTimeImmutable;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Modules\Announcements\Services\AnnouncementService;
use Flute\Core\Support\ElapsedTime;

/**
 * Record actions shared by the list and the page: duplicate, end now, delete; each gated on admin.announcements.
 */
final class AnnouncementActions
{
    /** @param list<string> $reload fragment ids to refresh after end/delete; empty = go to the list */
    public static function register(ActionRegistry $registry, array $reload): ActionRegistry
    {
        $after = static function (ActionResult $result) use ($reload): ActionResult {
            if ($reload === []) {
                return $result->location((string) url('/admin/announcements'));
            }
            foreach ($reload as $id) {
                $result->reload($id);
            }

            return $result;
        };

        return $registry
            ->register(self::descriptor('duplicateAnnouncement', static function (Announcement $a): ActionResult {
                $copy = self::copy($a);
                $copy->saveOrFail();
                AnnouncementService::forget();

                return ActionResult::make()
                    ->toast(__('admin-announcements.messages.duplicated'), 'success')
                    ->location((string) url('/admin/announcements/' . $copy->id));
            }))
            ->register(self::descriptor('endAnnouncement', static function (Announcement $a) use (
                $after,
            ): ActionResult {
                $now = new DateTimeImmutable();
                $a->endsAt = $now;
                if ($a->startsAt !== null && $a->startsAt > $now) {
                    $a->startsAt = ElapsedTime::shift($now, -1);
                }
                $a->saveOrFail();
                AnnouncementService::forget();

                return $after(ActionResult::make()->toast(__('admin-announcements.messages.ended'), 'success'));
            }))
            ->register(self::descriptor('deleteAnnouncement', static function (Announcement $a) use (
                $after,
            ): ActionResult {
                $a->delete();
                AnnouncementService::forget();

                return $after(ActionResult::make()->toast(__('admin-announcements.messages.deleted'), 'success'));
            }));
    }

    public static function find(PageContext $ctx): ?Announcement
    {
        $id = (int) ( $ctx->routeParam('id', '0') ?: $ctx->input('id') );

        $a = $id > 0 ? Announcement::findByPK($id) : null;

        return $a instanceof Announcement ? $a : null;
    }

    /** @param callable(Announcement): ActionResult $run */
    private static function descriptor(string $name, callable $run): ActionDescriptor
    {
        return ActionDescriptor::make($name)
            ->authorize('admin.announcements')
            ->handler(static function (PageContext $ctx) use ($run): ActionResult {
                $a = self::find($ctx);

                return $a === null
                    ? ActionResult::make()->toast(__('admin-announcements.messages.not_found'), 'error')
                    : $run($a);
            });
    }

    private static function copy(Announcement $a): Announcement
    {
        $copy = new Announcement();
        // @mago-expect analysis:mixed-assignment,invalid-member-selector — every public column of the entity
        foreach (get_object_vars($a) as $prop => $value) {
            if (!in_array($prop, ['id', 'createdAt', 'updatedAt'], true)) {
                $copy->{$prop} = $value;
            }
        }
        $copy->status = 'draft';

        return $copy;
    }
}
