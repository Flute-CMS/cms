<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Tests\Support\FluteTestCase;

final class DraftOpsTest extends FluteTestCase
{
    private function doc(array $sections = []): array
    {
        return [
            'version' => 1,
            'meta' => ['title' => 'Т', 'slug' => null, 'seo' => ['description' => '']],
            'sections' => $sections,
        ];
    }

    private function entry(string $id): array
    {
        return [
            'id' => $id,
            'type' => 'hero',
            'schemaVersion' => 1,
            'variant' => 'default',
            'settings' => ['title' => $id],
            'hidden' => false,
        ];
    }

    public function test_add_generates_id_and_appends_or_inserts(): void
    {
        $doc = DraftOps::addSection($this->doc(), 'hero', ['title' => 'Х'], 1);
        self::assertCount(1, $doc['sections']);
        $s = $doc['sections'][0];
        self::assertMatchesRegularExpression('/^s_[a-f0-9]{8}$/', $s['id']);
        self::assertSame(['type' => 'hero', 'schemaVersion' => 1, 'variant' => 'default'], [
            'type' => $s['type'],
            'schemaVersion' => $s['schemaVersion'],
            'variant' => $s['variant'],
        ]);
        self::assertFalse($s['hidden']);

        $doc = DraftOps::addSection($doc, 'rich-text', [], 1, 0);
        self::assertSame('rich-text', $doc['sections'][0]['type']); // вставка по индексу
        self::assertSame('hero', $doc['sections'][1]['type']);
    }

    public function test_remove_drops_only_that_section(): void
    {
        $doc = $this->doc([$this->entry('s_aaaa0001'), $this->entry('s_bbbb0002'), $this->entry('s_cccc0003')]);

        $doc = DraftOps::removeSection($doc, 's_bbbb0002');
        self::assertSame(['s_aaaa0001', 's_cccc0003'], array_column($doc['sections'], 'id'));
    }

    public function test_move_clamps_and_reorders(): void
    {
        $doc = $this->doc([$this->entry('s_aaaa0001'), $this->entry('s_bbbb0002'), $this->entry('s_cccc0003')]);
        $doc = DraftOps::moveSection($doc, 's_cccc0003', 0);
        self::assertSame(['s_cccc0003', 's_aaaa0001', 's_bbbb0002'], array_column($doc['sections'], 'id'));
        $doc = DraftOps::moveSection($doc, 's_cccc0003', 99); // clamp в конец
        self::assertSame('s_cccc0003', end($doc['sections'])['id']);
    }

    public function test_duplicate_gets_fresh_id_right_after_original(): void
    {
        $doc = $this->doc([$this->entry('s_aaaa0001'), $this->entry('s_bbbb0002')]);
        $doc = DraftOps::duplicateSection($doc, 's_aaaa0001');
        $ids = array_column($doc['sections'], 'id');
        self::assertCount(3, $ids);
        self::assertSame('s_aaaa0001', $ids[0]);
        self::assertNotSame('s_aaaa0001', $ids[1]);
        self::assertSame('s_bbbb0002', $ids[2]);
        self::assertSame($doc['sections'][0]['settings'], $doc['sections'][1]['settings']);
    }

    public function test_toggle_variant_settings_meta(): void
    {
        $doc = $this->doc([$this->entry('s_aaaa0001')]);
        $doc = DraftOps::toggleSection($doc, 's_aaaa0001');
        self::assertTrue($doc['sections'][0]['hidden']);
        $doc = DraftOps::setVariant($doc, 's_aaaa0001', 'cinematic');
        self::assertSame('cinematic', $doc['sections'][0]['variant']);
        $doc = DraftOps::applySettings($doc, 's_aaaa0001', ['title' => 'Новый']);
        self::assertSame(['title' => 'Новый'], $doc['sections'][0]['settings']);
        $doc = DraftOps::updateMeta($doc, [
            'title' => 'Имя',
            'slug' => 'home',
            'seo' => ['description' => 'д'],
            'junk' => 'x',
        ]);
        self::assertSame('Имя', $doc['meta']['title']);
        self::assertSame('home', $doc['meta']['slug']);
        self::assertSame('д', $doc['meta']['seo']['description']);
        self::assertArrayNotHasKey('junk', $doc['meta']);
    }

    public function test_unknown_section_id_throws(): void
    {
        $this->expectException(SectionDocumentException::class);
        DraftOps::removeSection($this->doc(), 's_missing1');
    }
}
