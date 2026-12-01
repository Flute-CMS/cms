<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Services\PublishedDocuments;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionPageServiceTest extends IntegrationTestCase
{
    private function doc(string $slug, string $title = 'Заголовок'): array
    {
        return [
            'version' => 1,
            'meta' => ['title' => $title, 'slug' => $slug, 'seo' => ['description' => '']],
            'sections' => [
                [
                    'id' => 's_' . bin2hex(random_bytes(4)),
                    'type' => 'hero',
                    'settings' => ['title' => $title],
                    'variant' => 'default',
                ],
            ],
        ];
    }

    public function test_full_lifecycle_with_cas(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $slug = 'svc-' . bin2hex(random_bytes(4));
        $page = null;

        try {
            $page = $service->create('Тестовая');
            self::assertSame(0, $page->revision);

            $rev = $service->saveDraft($page->id, $this->doc($slug), 0, 'Переименована');
            self::assertSame(1, $rev);

            try {
                $service->saveDraft($page->id, $this->doc($slug), 0);
                self::fail('expected StaleRevisionException');
            } catch (StaleRevisionException) {
                $this->addToAssertionCount(1);
            }

            // a slug change in the draft does not publish it
            $loaded = SectionPage::query()->where('id', $page->id)->fetchOne();
            self::assertSame('Переименована', $loaded->name);
            self::assertNull($loaded->slug);
            self::assertNull($loaded->published);

            // publish: the whole snapshot plus the denormalized slug
            $rev = $service->publish($page->id, $rev);
            self::assertSame(2, $rev);
            $loaded = SectionPage::query()->where('id', $page->id)->fetchOne();
            self::assertSame($slug, $loaded->slug);
            self::assertSame($slug, $loaded->published['meta']['slug']);
            self::assertNotNull($loaded->publishedAt);
            self::assertSame($app->get(SlugMap::class)->resolve($slug), $page->id);

            try {
                $service->publish($page->id, 0);
                self::fail('expected StaleRevisionException');
            } catch (StaleRevisionException) {
                $this->addToAssertionCount(1);
            }

            $rev = $service->unpublish($page->id, $rev);
            $loaded = SectionPage::query()->where('id', $page->id)->fetchOne();
            self::assertNull($loaded->slug);
            self::assertNull($loaded->published);
            self::assertNull($app->get(SlugMap::class)->resolve($slug));
        } finally {
            if ($page !== null && isset($page->id)) {
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
            $app->get(SlugMap::class)->invalidate();
        }
    }

    public function test_the_stored_copy_of_a_published_page_follows_every_write(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $slug = 'pub-' . bin2hex(random_bytes(4));
        $page = $service->create('Stored');

        try {
            $rev = $service->saveDraft($page->id, $this->doc($slug, 'One'), 0);
            self::assertNull(PublishedDocuments::page($page->id)?->published, 'a draft is never stored');

            $rev = $service->publish($page->id, $rev);
            self::assertSame('One', PublishedDocuments::page($page->id)->published['meta']['title']);

            $rev = $service->publish($page->id, $service->saveDraft($page->id, $this->doc($slug, 'Two'), $rev));
            self::assertSame('Two', PublishedDocuments::page($page->id)->published['meta']['title']);

            $row = SectionPage::query()->where('id', $page->id)->fetchOne();
            $row->published = ['meta' => ['title' => 'Three']] + $row->published;
            $row->saveOrFail();
            self::assertSame('Three', PublishedDocuments::page($page->id)->published['meta']['title']);

            $row->delete();
            self::assertNull(PublishedDocuments::page($page->id));
        } finally {
            SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            $app->get(SlugMap::class)->invalidate();
        }
    }

    public function test_reserved_and_taken_slugs_are_rejected_before_publish(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);
        $a = null;
        $b = null;

        try {
            $a = $service->create('A');
            // reserved: both the core list and a real system route
            foreach (['admin', 'login'] as $reserved) {
                try {
                    $service->saveDraft($a->id, $this->doc($reserved), $a->revision);
                    self::fail("slug '{$reserved}' должен быть отклонён");
                } catch (SectionDocumentException $e) {
                    self::assertSame('reserved', $e->errors['meta.slug']);
                }
            }

            $slug = 'taken-' . bin2hex(random_bytes(4));
            $rev = $service->saveDraft($a->id, $this->doc($slug), 0);
            $service->publish($a->id, $rev);

            $b = $service->create('B');
            try {
                $service->saveDraft($b->id, $this->doc($slug), 0);
                self::fail('занятый slug должен быть отклонён');
            } catch (SectionDocumentException $e) {
                self::assertSame('taken', $e->errors['meta.slug']);
            }

            try {
                $service->publish($b->id, 0);
                self::fail('publish без slug должен быть отклонён');
            } catch (SectionDocumentException $e) {
                self::assertSame('required_for_publish', $e->errors['meta.slug']);
            }
        } finally {
            foreach ([$a, $b] as $page) {
                if ($page !== null && isset($page->id)) {
                    SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
                }
            }
            $app->get(SlugMap::class)->invalidate();
        }
    }

    public function test_a_page_whose_draft_is_its_published_copy_is_not_dirty_even_when_it_fails_validation(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $service = $app->get(SectionPageService::class);

        $doc = $this->doc('svc-' . bin2hex(random_bytes(4)));
        $doc['sections'] = array_fill(0, 51, $doc['sections'][0]);
        $page = new SectionPage();
        $page->draft = $doc;
        $page->published = $doc;

        self::assertFalse($service->isDirty($page));

        $page->draft = $this->doc('svc-' . bin2hex(random_bytes(4)));
        self::assertTrue($service->isDirty($page));
    }
}
