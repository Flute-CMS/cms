<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionPageEntityTest extends IntegrationTestCase
{
    public function test_json_snapshot_roundtrip_and_defaults(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();

        $page = new SectionPage();
        $page->name = 'entity-roundtrip-' . bin2hex(random_bytes(4));
        $page->draft = [
            'version' => 1,
            'meta' => ['title' => 'Тест', 'slug' => null, 'seo' => ['description' => '']],
            'sections' => [],
        ];
        try {
            $page->saveOrFail();

            $loaded = SectionPage::query()->where('id', $page->id)->fetchOne();
            self::assertNotNull($loaded);
            self::assertSame(0, $loaded->revision);
            self::assertNull($loaded->slug);
            self::assertNull($loaded->published);
            self::assertSame('Тест', $loaded->draft['meta']['title']);
            self::assertSame([], $loaded->draft['sections']);
        } finally {
            if (isset($page->id)) {
                // Batch query delete is broken in this Cycle build; delete the loaded row.
                SectionPage::query()->where('id', $page->id)->fetchOne()?->delete();
            }
        }
    }
}
