<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Renderer\ZoneRenderer;
use PHPUnit\Framework\TestCase;

final class ZoneDraftViewTest extends TestCase
{
    protected function tearDown(): void
    {
        ZoneRenderer::showDraftsWhen(null);
    }

    public function test_nobody_is_shown_a_draft_until_an_editor_binds_the_view(): void
    {
        self::assertFalse(ZoneRenderer::shared());
    }

    public function test_a_share_link_shows_zone_drafts_through_the_bound_view(): void
    {
        ZoneRenderer::showDraftsWhen(static fn(bool $editor): string => ZoneRenderer::DRAFT_SHARED);
        self::assertTrue(ZoneRenderer::shared());

        ZoneRenderer::showDraftsWhen(static fn(bool $editor): string => ZoneRenderer::DRAFT_PREVIEW);
        self::assertFalse(ZoneRenderer::shared());
    }

    public function test_a_shared_draft_has_no_address_for_a_live_block_to_poll(): void
    {
        $context = new \ReflectionMethod(ZoneRenderer::class, 'context');

        self::assertSame('zone/shell.header', $context->invoke(null, 'shell.header', false)->document);

        // The live fragment serves the published block: polling it would swap the draft on screen for the live one.
        ZoneRenderer::showDraftsWhen(static fn(bool $editor): string => ZoneRenderer::DRAFT_SHARED);
        self::assertNull($context->invoke(null, 'shell.header', false)->document);
    }

    public function test_a_view_that_fails_shows_the_published_site(): void
    {
        ZoneRenderer::showDraftsWhen(static fn(bool $editor): string => throw new \RuntimeException('no session'));
        self::assertFalse(ZoneRenderer::shared());
    }

    public function test_the_zone_renderers_never_import_the_editor(): void
    {
        foreach (['ZoneRenderer', 'ModuleDocumentRenderer'] as $class) {
            $source = (string) file_get_contents(
                dirname(__DIR__, 3) . '/app/Core/Modules/Sections/Renderer/' . $class . '.php',
            );
            self::assertStringNotContainsString('Modules\\Studio\\', $source);
        }
    }
}
