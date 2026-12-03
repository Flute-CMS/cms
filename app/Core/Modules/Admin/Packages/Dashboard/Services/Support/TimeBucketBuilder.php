<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Dashboard\Services\Support;

use Carbon\Carbon;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Time-bucket boundaries and labels for dashboard charts, in the DB timezone.
 */
class TimeBucketBuilder
{
    /**
     * @return array{buckets: array<int, array{start: DateTimeImmutable, end: DateTimeImmutable}>, labels: array<int, string>, groupBy: string}
     */
    public function buildBuckets(DateTimeImmutable $now, int $periodDays, DateTimeZone $dbTz): array
    {
        if ($periodDays <= 14) {
            $groupBy = 'day';
            $pointsCount = $periodDays;
            $dateFormat = 'D';
        } elseif ($periodDays <= 90) {
            $groupBy = 'week';
            $pointsCount = (int) ceil($periodDays / 7);
            $dateFormat = 'd M';
        } else {
            $groupBy = 'month';
            $pointsCount = (int) ceil($periodDays / 30);
            $dateFormat = 'M Y';
        }

        $buckets = [];
        $labels = [];

        if ($groupBy === 'day') {
            $startDate = $now->modify('-' . ( $periodDays - 1 ) . ' days')->setTime(0, 0);
            for ($i = 0; $i < $pointsCount; $i++) {
                $bucketStart = $startDate->modify("+{$i} day");
                $bucketEnd = $bucketStart->modify('+1 day');
                $labels[] = Carbon::parse($bucketStart)->translatedFormat($dateFormat);
                $buckets[] = [
                    'start' => $bucketStart->setTimezone($dbTz),
                    'end' => $bucketEnd->setTimezone($dbTz),
                ];
            }
        } elseif ($groupBy === 'week') {
            $startDate = $now->modify('-' . ( ( $pointsCount * 7 ) - 1 ) . ' days')->setTime(0, 0);
            for ($i = 0; $i < $pointsCount; $i++) {
                $bucketStart = $startDate->modify('+' . ( $i * 7 ) . ' days');
                $bucketEnd = $bucketStart->modify('+7 days');
                $labels[] = Carbon::parse($bucketStart)->translatedFormat($dateFormat);
                $buckets[] = [
                    'start' => $bucketStart->setTimezone($dbTz),
                    'end' => $bucketEnd->setTimezone($dbTz),
                ];
            }
        } else {
            $startDate = $now->modify('-' . $pointsCount . ' months');
            for ($i = 0; $i < $pointsCount; $i++) {
                $bucketStart = $startDate->modify('+' . $i . ' month');
                $bucketEnd = $bucketStart->modify('+1 month');
                $labels[] = Carbon::parse($bucketStart)->translatedFormat($dateFormat);
                $buckets[] = [
                    'start' => $bucketStart->setTimezone($dbTz),
                    'end' => $bucketEnd->setTimezone($dbTz),
                ];
            }
        }

        return [
            'buckets' => $buckets,
            'labels' => $labels,
            'groupBy' => $groupBy,
        ];
    }
}
