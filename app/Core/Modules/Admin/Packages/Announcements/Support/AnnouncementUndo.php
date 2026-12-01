<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Announcements\Support;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Modules\Announcements\Services\AnnouncementService;

/**
 * Journal shape for undo. Dates are DateTimeImmutable and the journal is JSON, so they travel as ISO strings.
 */
final class AnnouncementUndo
{
    public const ENTITY = '@announcement';

    private const DATES = ['countdownAt', 'startsAt', 'endsAt'];

    /** @return array<string, mixed> */
    public static function state(Announcement $a): array
    {
        $state = [];
        // @mago-expect analysis:mixed-assignment — every public column of the entity
        foreach (get_object_vars($a) as $prop => $value) {
            if (!in_array($prop, ['id', 'createdAt', 'updatedAt'], true)) {
                $state[(string) $prop] = $value instanceof DateTimeImmutable ? $value->format(DATE_ATOM) : $value;
            }
        }

        return $state;
    }

    /** @param array<string, mixed>|null $before null = the run created it */
    public static function restore(int $id, ?array $before): ?string
    {
        $a = Announcement::findByPK($id);

        if ($before === null) {
            if ($a instanceof Announcement) {
                $a->delete();
            }
            AnnouncementService::forget();

            return null;
        }

        if (!$a instanceof Announcement) {
            return "announcement #{$id} no longer exists";
        }

        // @mago-expect analysis:mixed-assignment — journal rows are JSON
        foreach ($before as $prop => $value) {
            if (!property_exists($a, $prop) || in_array($prop, ['id', 'createdAt', 'updatedAt'], true)) {
                continue;
            }
            $a->{$prop} = in_array($prop, self::DATES, true)
                ? ( is_string($value) && $value !== '' ? new DateTimeImmutable($value) : null )
                : $value;
        }
        $a->saveOrFail();
        AnnouncementService::forget();

        return null;
    }
}
