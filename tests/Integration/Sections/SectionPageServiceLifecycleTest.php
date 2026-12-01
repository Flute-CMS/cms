<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionPageServiceLifecycleTest extends IntegrationTestCase
{
    public function test_discard_restores_published_or_resets_to_empty(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $slug = 'lc-' . bin2hex(random_bytes(4));
        $page = null;

        try {
            $page = $service->create('Discard');
            $rev = $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'Черновик', 'slug' => $slug, 'seo' => ['description' => '']],
                    'sections' => [['id' => 's_x0000001', 'type' => 'hero', 'settings' => ['title' => 'Ч']]],
                ],
                0,
            );
            $rev = $service->discardDraft($page->id, $rev);
            $loaded = SectionPage::query()->where('id', $page->id)->fetchOne();
            self::assertSame([], $loaded->draft['sections']);

            $rev = $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'V1', 'slug' => $slug, 'seo' => ['description' => '']],
                    'sections' => [['id' => 's_x0000001', 'type' => 'hero', 'settings' => ['title' => 'V1']]],
                ],
                $rev,
            );
            $rev = $service->publish($page->id, $rev);
            $rev = $service->saveDraft(
                $page->id,
                [
                    'version' => 1,
                    'meta' => ['title' => 'V2-brk', 'slug' => $slug, 'seo' => ['description' => '']],
                    'sections' => [],
                ],
                $rev,
            );
            $rev = $service->discardDraft($page->id, $rev);
            $loaded = SectionPage::query()->where('id', $page->id)->fetchOne();
            self::assertSame('V1', $loaded->draft['meta']['title']);
            self::assertSame($loaded->published, $loaded->draft);
        } finally {
            if ($page !== null && isset($page->id)) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            $app->get(SlugMap::class)->invalidate();
        }
    }

    public function test_delete_is_cas_guarded(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);

        $page = $service->create('Del');
        try {
            $service->delete($page->id, 99); // stale
            self::fail('expected StaleRevisionException');
        } catch (StaleRevisionException) {
            $this->addToAssertionCount(1);
        }

        $service->delete($page->id, 0);
        self::assertNull(SectionPage::query()->where('id', $page->id)->fetchOne());
    }

    public function test_publish_missing_page_is_stale(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);

        $this->expectException(StaleRevisionException::class);
        $service->publish(999999999, 0);
    }
}
