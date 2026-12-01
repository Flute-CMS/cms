<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionZone;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Zones reuse the page snapshot and CAS flow: revision versions the whole row and every mutator is an SQL CAS; a zone has no meta, so its draft carries no meta key.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionZoneServiceTest extends IntegrationTestCase
{
    private const ZONE = 'demo.above';

    public function test_ensure_zone_is_idempotent_and_meta_less(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);

        try {
            $zone = $service->ensureZone(self::ZONE);
            self::assertSame(self::ZONE, $zone->key);
            self::assertSame(['version' => 1, 'sections' => []], $zone->draft);
            self::assertNull($zone->published);
            self::assertSame(0, $zone->revision);

            $again = $service->ensureZone(self::ZONE);
            self::assertSame($zone->id, $again->id, 'ensureZone не должен плодить строки');
            self::assertCount(1, SectionZone::query()->where('key', self::ZONE)->fetchAll());
        } finally {
            $this->cleanup();
        }
    }

    public function test_save_draft_cas_and_publish_lifecycle(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);

        try {
            $zone = $service->ensureZone(self::ZONE);

            $rev = $service->saveZoneDraft(
                self::ZONE,
                [
                    'version' => 1,
                    'sections' => [
                        [
                            'id' => 'z_hero01',
                            'type' => 'hero',
                            'settings' => ['title' => 'ЗОНА-МАРКЕР', 'junk' => 'drop-me'],
                        ],
                    ],
                ],
                0,
            );
            self::assertSame(1, $rev);

            $loaded = SectionZone::query()->where('key', self::ZONE)->fetchOne();
            self::assertSame('ЗОНА-МАРКЕР', $loaded->draft['sections'][0]['settings']['title']);
            self::assertArrayNotHasKey(
                'junk',
                $loaded->draft['sections'][0]['settings'],
                'нормализатор дропает unknown keys',
            );
            self::assertArrayNotHasKey('meta', $loaded->draft, 'у зоны меты нет');

            try {
                $service->saveZoneDraft(self::ZONE, ['version' => 1, 'sections' => []], 0);
                self::fail('expected StaleRevisionException');
            } catch (StaleRevisionException) { // @mago-expect lint:no-empty-catch-clause — ожидаемое исключение и есть проверка
            }

            // publish: published is the draft the client saw (CAS)
            $rev = $service->publishZone(self::ZONE, $rev);
            $loaded = SectionZone::query()->where('key', self::ZONE)->fetchOne();
            self::assertNotNull($loaded->publishedAt);
            self::assertSame($loaded->draft, $loaded->published);
            self::assertSame(2, $loaded->revision);

            $rev = $service->saveZoneDraft(self::ZONE, ['version' => 1, 'sections' => []], $rev);
            $rev = $service->discardZoneDraft(self::ZONE, $rev);
            $loaded = SectionZone::query()->where('key', self::ZONE)->fetchOne();
            self::assertSame($loaded->published, $loaded->draft);
            self::assertSame('ЗОНА-МАРКЕР', $loaded->draft['sections'][0]['settings']['title']);

            $rev = $service->unpublishZone(self::ZONE, $rev);
            $loaded = SectionZone::query()->where('key', self::ZONE)->fetchOne();
            self::assertNull($loaded->published);
            self::assertNull($loaded->publishedAt);
            $rev = $service->discardZoneDraft(self::ZONE, $rev);
            $loaded = SectionZone::query()->where('key', self::ZONE)->fetchOne();
            self::assertSame(['version' => 1, 'sections' => []], $loaded->draft);

            try {
                $service->publishZone(self::ZONE, 99);
                self::fail('expected StaleRevisionException');
            } catch (StaleRevisionException) { // @mago-expect lint:no-empty-catch-clause — ожидаемое исключение и есть проверка
            }
        } finally {
            $this->cleanup();
        }
    }

    public function test_missing_zone_row_is_stale(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);

        $this->expectException(StaleRevisionException::class);
        $service->publishZone('demo.below', 0);
    }

    private function cleanup(): void
    {
        foreach (SectionZone::query()->fetchAll() as $zone) {
            $zone->delete();
        }
    }
}
