<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Cycle\Database\Injection\Fragment;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Revisions\ShareLinks;
use Flute\Core\Modules\Studio\Revisions\SiteVersions;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Publish stores page documents; restore brings a draft back without publishing it.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SiteVersionsFlowTest extends IntegrationTestCase
{
    public function test_publish_keeps_page_documents_and_restore_brings_them_back_into_the_draft(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $pages = $app->get(SectionPageService::class);
        $publisher = $app->get(SitePublisher::class);
        $versions = $app->get(SiteVersions::class);
        $page = null;

        try {
            db()->delete(SitePublisher::VERSIONS)->run();

            $page = $pages->create('Versions flow');
            $revision = $pages->saveDraft($page->id, self::doc('versions-flow', 'First'), $page->revision);
            $publisher->publish([], [$page->id]);
            $published = $publisher->history()[0];

            self::assertSame(
                'First',
                self::title($versions->store()->state($published['id'])['docs'][$page->id]['doc']),
            );

            $pages->saveDraft($page->id, self::doc('versions-flow', 'Second'), $revision + 1);
            $result = $versions->restore($published['id'], static fn(): bool => true, true);

            // Other pages of the shared flute_test DB may carry unpublished drafts too; restore rewinds those as well.
            self::assertContains($page->id, $result['pages']);
            self::assertGreaterThan(0, $result['checkpoint']);
            self::assertSame('First', self::title(self::row($page->id)['draft']));
            self::assertSame('First', self::title(self::row($page->id)['published']), 'the live page never moved');

            // The checkpoint taken before the restore holds "Second": restoring it is the undo.
            $versions->restore($result['checkpoint'], static fn(): bool => true, true, false);
            self::assertSame('Second', self::title(self::row($page->id)['draft']));

            self::assertSame('First', self::title($versions->frozen($published['id'])?->page($page->id) ?? []));
            self::assertSame('Second', self::title($versions->frozenDraft()->page($page->id) ?? []));
            self::assertTrue($versions->frozenDraft()->shared);
        } finally {
            if ($page !== null) {
                db()->delete('section_pages', ['id' => $page->id])->run();
            }

            db()->delete(SitePublisher::VERSIONS)->run();
            db()->delete(SiteLayers::TABLE)->run();
        }
    }

    public function test_restore_never_brings_back_html_code_for_an_editor_without_the_right(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $pages = $app->get(SectionPageService::class);
        $versions = $app->get(SiteVersions::class);
        $page = null;
        $html = static fn(string $code): array => [
            ...self::doc('versions-html', 'Html'),
            'sections' => [['id' => 'h1', 'type' => 'ui.html', 'settings' => ['code' => $code]]],
        ];

        try {
            $page = $pages->create('Versions html');
            // The owner's own writes, made where no one is signed in to make them.
            $put = static fn(string $code): int => db()->update(
                'section_pages',
                [
                    'draft' => json_encode($html($code), JSON_UNESCAPED_SLASHES),
                    'revision' => new Fragment('revision + 1'),
                ],
                ['id' => $page->id],
            )->run();
            $put('<b>old</b>');
            $checkpoint = $versions->checkpoint();
            $put('<b>new</b>');

            // No signed-in owner here: the version's code is someone else's to bring back.
            $result = $versions->restore($checkpoint, static fn(): bool => false, true, false);

            self::assertContains('page:' . $page->id, $result['skipped']);
            self::assertStringContainsString('<b>new</b>', (string) self::row($page->id)['draft']);
        } finally {
            if ($page !== null) {
                db()->delete('section_pages', ['id' => $page->id])->run();
            }

            db()->delete(SitePublisher::VERSIONS, ['id' => ['>=' => $checkpoint ?? PHP_INT_MAX]])->run();
        }
    }

    public function test_share_links_live_in_the_real_table(): void
    {
        $app = $this->bootApp('/');
        $links = $app->get(ShareLinks::class);

        try {
            $made = $links->create('1h', null, '/', null);

            self::assertSame($made['id'], $links->resolve($made['token'])['id'] ?? null);
            self::assertTrue($links->revoke($made['id']));
            self::assertNull($links->resolve($made['token']));
        } finally {
            db()->delete(ShareLinks::TABLE)->run();
        }
    }

    private static function doc(string $slug, string $title): array
    {
        return [
            'version' => 3,
            'meta' => ['title' => $title, 'slug' => $slug, 'seo' => ['description' => '']],
            'sections' => [],
        ];
    }

    private static function title(mixed $doc): string
    {
        $doc = is_string($doc) ? json_decode($doc, true) : $doc;

        return is_array($doc) ? (string) ( $doc['meta']['title'] ?? '' ) : '';
    }

    private static function row(int $id): array
    {
        $row = db()->select('draft', 'published')->from('section_pages')->where('id', $id)->run()->fetch();

        return is_array($row) ? $row : [];
    }
}
