<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Wire\StudioPickersSurface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The link picker lists live pages by their address and never-published ones by their draft's. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PickerPagesTest extends IntegrationTestCase
{
    public function test_live_and_draft_only_pages_are_listed(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $pages = $app->get(SectionPageService::class);
        $doc = static fn(string $slug): array => [
            'version' => 3,
            'meta' => ['title' => $slug, 'slug' => $slug, 'seo' => ['description' => '']],
            'sections' => [],
        ];
        $live = $pages->create('Picker live');
        $draft = $pages->create('Picker draft');

        try {
            $pages->publish($live->id, $pages->saveDraft($live->id, $doc('picker-live'), $live->revision));
            $pages->saveDraft($draft->id, $doc('picker-draft'), $draft->revision);

            $urls = array_column(
                ( new \ReflectionMethod(StudioPickersSurface::class, 'pages') )->invoke(null),
                'url',
                'label',
            );

            self::assertSame('/picker-live', $urls['Picker live'] ?? null);
            self::assertSame('/picker-draft', $urls['Picker draft'] ?? null);
        } finally {
            db()->delete('section_pages', ['id' => ['IN' => new \Cycle\Database\Injection\Parameter([
                $live->id,
                $draft->id,
            ])]])->run();
        }
    }
}
