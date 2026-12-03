<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Content\PageAudit;
use Flute\Tests\Support\FluteTestCase;

final class PageAuditTest extends FluteTestCase
{
    public function test_no_document_means_the_home_row_tells_the_owner_to_build_one(): void
    {
        $rows = PageAudit::rows([], [], [], []);

        self::assertCount(1, $rows);
        self::assertSame('/', $rows[0]['page']);
        self::assertSame(PageAudit::HOME_MISSING, $rows[0]['issue']);
        self::assertSame('no', $rows[0]['serves']);
        self::assertStringContainsString('studio:adopt-home --write', PageAudit::problems($rows)[0]['hint']);
    }

    public function test_home_candidate_tiers_are_ordered_slug_then_draft_then_name_then_no_slug(): void
    {
        $documents = [
            self::document(4),
            self::document(3, ['name' => 'Home']),
            self::document(2, ['draft_slug' => 'home']),
            self::document(1, ['slug' => 'home', 'has_published' => true, 'published_at' => '2026-07-28 10:00']),
        ];

        self::assertSame(1, PageAudit::homeDocument($documents)['id']);
        self::assertSame(2, PageAudit::homeDocument(array_slice($documents, 0, 3))['id']);
        self::assertSame(3, PageAudit::homeDocument(array_slice($documents, 0, 2))['id']);
        self::assertSame(4, PageAudit::homeDocument(array_slice($documents, 0, 1))['id']);
    }

    public function test_candidates_of_the_same_tier_are_all_reported_so_the_command_can_refuse(): void
    {
        $candidates = PageAudit::homeCandidates([self::document(7), self::document(8)]);

        self::assertSame(PageAudit::BY_ONLY_DRAFT, $candidates['reason']);
        self::assertSame([7, 8], array_column($candidates['pages'], 'id'));
    }

    public function test_a_candidate_that_is_not_slugged_home_keeps_the_slash_on_the_theme_fallback(): void
    {
        $documents = [self::document(1, [
            'name' => 'Home',
            'slug' => 'puck-test',
            'has_published' => true,
            'published_at' => '2026-07-20 14:34',
        ])];

        $rows = PageAudit::rows($documents, [], [], ['puck-test' => 1]);

        self::assertSame(PageAudit::HOME_NOT_ADOPTED, $rows[0]['issue']);
        self::assertSame('no', $rows[0]['serves']);
        self::assertSame('/puck-test', $rows[1]['page']);
        self::assertSame('yes', $rows[1]['serves']);
    }

    public function test_a_never_published_document_is_named_as_the_silent_404(): void
    {
        $rows = PageAudit::rows([self::document(160, ['draft_slug' => 'probe'])], [], [], []);
        $problems = PageAudit::problems($rows);

        self::assertSame(PageAudit::DRAFT_ONLY, $rows[1]['issue']);
        self::assertStringContainsString('404s without a word', $problems[1]['hint']);
    }

    public function test_a_published_snapshot_without_published_at_gets_its_own_line(): void
    {
        $document = self::document(5, ['slug' => 'about', 'has_published' => true, 'published_at' => null]);

        $rows = PageAudit::rows([$document], [], [], ['about' => 5]);
        $problems = PageAudit::problems($rows);

        self::assertSame(PageAudit::NO_PUBLISHED_AT, $rows[1]['issue']);
        self::assertSame('no date', $rows[1]['published']);
        self::assertSame('no', $rows[1]['serves']);
        self::assertStringContainsString('published_at is empty', $problems[1]['hint']);
        self::assertStringContainsString('404s silently', $problems[1]['hint']);
    }

    public function test_a_real_route_on_the_same_slug_beats_the_document(): void
    {
        $document = self::document(30, [
            'slug' => 'news',
            'has_published' => true,
            'published_at' => '2026-07-27 17:32',
        ]);

        $rows = PageAudit::rows([$document], [], ['news'], ['news' => 30]);

        self::assertSame(PageAudit::SHADOWED, $rows[1]['issue']);
        self::assertStringContainsString('/news', PageAudit::problems($rows)[1]['hint']);
    }

    public function test_a_published_row_the_slug_map_does_not_return_points_at_the_cache(): void
    {
        $document = self::document(9, [
            'slug' => 'guides',
            'has_published' => true,
            'published_at' => '2026-07-27 17:32',
        ]);

        $rows = PageAudit::rows([$document], [], [], []);

        self::assertSame(PageAudit::STALE_MAP, $rows[1]['issue']);
        self::assertStringContainsString('cache:clear', PageAudit::problems($rows)[1]['hint']);
    }

    public function test_a_legacy_page_without_a_document_carries_its_own_route_into_the_hint(): void
    {
        $rows = PageAudit::rows([], [['id' => 13, 'route' => '/rules', 'slug' => 'rules']], [], []);
        $problems = PageAudit::problems($rows);

        self::assertSame(PageAudit::NO_DOCUMENT, $rows[1]['issue']);
        self::assertSame('legacy', $rows[1]['kind']);
        self::assertStringContainsString('studio:adopt-page /rules --write', $problems[1]['hint']);
    }

    public function test_the_legacy_page_on_the_root_is_sent_to_adopt_home_not_adopt_page(): void
    {
        $rows = PageAudit::rows([], [['id' => 1, 'route' => '/', 'slug' => 'home']], [], []);

        self::assertSame(PageAudit::LEGACY_HOME, $rows[1]['issue']);
        self::assertStringContainsString('studio:adopt-home --write', PageAudit::problems($rows)[1]['hint']);
    }

    public function test_a_cutover_document_shows_the_address_the_content_moved_to(): void
    {
        $document = self::document(15, [
            'slug' => 'shop-category-123',
            'legacy_page_id' => 2,
            'state' => 'cutover',
            'has_published' => true,
            'published_at' => '2026-07-27 17:32',
        ]);

        $rows = PageAudit::rows(
            [$document],
            [['id' => 2, 'route' => '/shop/category/123', 'slug' => 'shop-category-123']],
            [],
            ['shop-category-123' => 15],
        );

        self::assertSame('/shop/category/123 -> /shop-category-123', $rows[1]['page']);
        self::assertSame('yes', $rows[1]['serves']);
        self::assertSame([], array_slice(PageAudit::problems($rows), 1));
    }

    public function test_adoption_needs_a_home_slug_a_snapshot_and_a_date(): void
    {
        self::assertFalse(PageAudit::isAdopted(self::document(1, ['slug' => 'home'])));
        self::assertFalse(PageAudit::isAdopted(self::document(1, ['slug' => 'home', 'has_published' => true])));
        self::assertFalse(PageAudit::isAdopted(self::document(1, ['has_published' => true, 'published_at' => 'now'])));
        self::assertTrue(PageAudit::isAdopted(self::document(1, [
            'slug' => 'home',
            'has_published' => true,
            'published_at' => 'now',
        ])));
    }

    public function test_another_published_home_is_reported_so_the_command_can_demand_force(): void
    {
        $documents = [
            self::document(1, ['slug' => 'home', 'has_published' => true, 'published_at' => 'now']),
            self::document(160),
        ];

        self::assertSame(1, PageAudit::publishedHomeOwner($documents, 160)['id']);
        self::assertNull(PageAudit::publishedHomeOwner($documents, 1));
    }

    public function test_the_legacy_root_counts_as_claimed_only_after_cutover(): void
    {
        $converted = [self::document(160, ['legacy_page_id' => 1, 'state' => 'converted'])];
        $cutover = [self::document(160, ['legacy_page_id' => 1, 'state' => 'cutover'])];

        self::assertFalse(PageAudit::isClaimed($converted, 1, 'cutover'));
        self::assertTrue(PageAudit::isClaimed($cutover, 1, 'cutover'));
        self::assertFalse(PageAudit::isClaimed($cutover, 2, 'cutover'));
    }

    public function test_legacy_home_row_is_flagged_while_no_home_document_is_published(): void
    {
        $issues = array_column(PageAudit::problems(PageAudit::rows([], [self::legacyHome()], [], [])), 'issue');

        self::assertContains(PageAudit::LEGACY_HOME, $issues);
    }

    public function test_legacy_home_row_is_inert_once_the_document_is_published(): void
    {
        // The document owns "/" whether or not a cutover link was ever recorded,
        // so the legacy row is not something the owner must act on.
        $rows = PageAudit::rows([self::publishedHome()], [self::legacyHome()], [], ['home' => 225]);

        self::assertSame([], array_column(PageAudit::problems($rows), 'issue'));
    }

    public function test_adopted_home_does_not_silence_other_legacy_rows(): void
    {
        $rows = PageAudit::rows(
            [self::publishedHome()],
            [self::legacyHome(), ['id' => 2, 'route' => '/about', 'slug' => 'about']],
            [],
            ['home' => 225],
        );

        self::assertSame([PageAudit::NO_DOCUMENT], array_column(PageAudit::problems($rows), 'issue'));
    }

    public function test_draft_only_home_still_flags_the_legacy_row(): void
    {
        $draftOnly = self::document(225, ['name' => 'Home', 'draft_slug' => 'home']);
        $issues = array_column(
            PageAudit::problems(PageAudit::rows([$draftOnly], [self::legacyHome()], [], [])),
            'issue',
        );

        self::assertContains(PageAudit::LEGACY_HOME, $issues);
    }

    /** @return array<string, mixed> */
    private static function legacyHome(): array
    {
        return ['id' => 1, 'route' => '/', 'slug' => 'home'];
    }

    /** @return array<string, mixed> */
    private static function publishedHome(): array
    {
        return self::document(225, [
            'name' => 'Home',
            'slug' => 'home',
            'draft_slug' => 'home',
            'has_published' => true,
            'published_at' => '2026-07-29 00:00:00',
            'sections' => 3,
        ]);
    }

    private static function document(int $id, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'name' => 'Page ' . $id,
            'slug' => null,
            'draft_slug' => null,
            'has_published' => false,
            'published_at' => null,
            'legacy_page_id' => null,
            'state' => '',
            'revision' => 0,
            'sections' => 0,
        ], $overrides);
    }
}
