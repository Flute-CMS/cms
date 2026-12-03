<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Sections\ModuleZones;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Tests\Support\FluteTestCase;

final class ModuleZonesTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The owner list is static and shared by the whole suite: start every test from "nobody registered".
        ( new \ReflectionProperty(ModuleZones::class, 'owners') )->setValue(null, []);
    }

    public function test_any_owner_registers_its_zones_above_and_below(): void
    {
        $registry = new ZoneRegistry();
        ModuleZones::register('board', 'board.zones.title', $registry);

        foreach (['above', 'below'] as $slot) {
            self::assertSame(
                ['label' => 'sections.zones.slots.' . $slot, 'owner' => 'board'],
                $registry->get('board.' . $slot),
            );
        }

        self::assertCount(2, $registry->all());
        self::assertTrue(ModuleZones::has('board'));
        self::assertContains('board.above', ModuleZones::keys());
        self::assertSame('board', ModuleZones::owner('board.below'));
        self::assertSame('board.zones.title', ModuleZones::ownerLabel('board.above'));
    }

    public function test_only_registered_keys_resolve_to_an_owner(): void
    {
        ModuleZones::register('board', 'board.zones.title', new ZoneRegistry());

        self::assertNull(ModuleZones::owner('board.middle'), 'придуманный слот не проходит');
        self::assertNull(ModuleZones::owner('wiki.above'), 'незарегистрированный владелец не проходит');
        self::assertSame('', ModuleZones::ownerLabel('wiki.above'));
        self::assertFalse(ModuleZones::has('wiki'));
    }

    public function test_owner_name_must_fit_a_zone_key(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ModuleZones::register('My.Board', 'board.zones.title', new ZoneRegistry());
    }

    public function test_core_names_no_owner_itself(): void
    {
        self::assertSame(
            ['ABOVE', 'BELOW', 'SLOTS'],
            array_keys(( new \ReflectionClass(ModuleZones::class) )->getConstants()),
            'закрытый список владельцев вернулся в ядро',
        );
    }

    public function test_owner_with_a_stored_zone_is_adopted_under_the_fallback_label(): void
    {
        $registry = new ZoneRegistry();
        ModuleZones::register('gallery', 'gallery.title', $registry);

        ModuleZones::adopt(['clans.below', 'gallery.above', 'tracker.page', 'footer.blocks', 'junk'], $registry);

        self::assertTrue($registry->has('clans.above'), 'сохранённая зона тянет за собой обе зоны владельца');
        self::assertTrue($registry->has('clans.below'));
        self::assertSame('sections.zones.owners.clans', ModuleZones::ownerLabel('clans.above'));
        self::assertSame('gallery.title', ModuleZones::ownerLabel('gallery.above'), 'своя подпись не затирается');
        self::assertFalse(ModuleZones::has('tracker'), 'документ объявляет ModuleDocuments, а не зона');
        self::assertFalse(ModuleZones::has('footer'));

        ModuleZones::register('clans', 'clans.title', $registry);
        self::assertSame('clans.title', ModuleZones::ownerLabel('clans.above'), 'модуль заменяет запасную подпись');
    }

    public function test_zone_holds_twenty_five_blocks_and_refuses_the_twenty_sixth(): void
    {
        self::assertSame(25, DocumentNormalizer::MAX_ZONE_SECTIONS);

        $doc = ['version' => 2, 'sections' => []];

        for ($i = 0; $i < DocumentNormalizer::MAX_ZONE_SECTIONS; $i++) {
            $doc = DraftOps::addSection($doc, 'rich-text', ['content' => '<p>x</p>'], 1);
        }

        self::assertCount(25, $doc['sections']);
        self::assertSame(25, DraftOps::roomOf($doc), 'у зоны свой потолок');

        try {
            DraftOps::addSection($doc, 'rich-text', ['content' => '<p>x</p>'], 1);
            self::fail('26-й блок в зоне должен быть отклонён');
        } catch (SectionDocumentException $exception) {
            self::assertSame(['sections' => 'too_many'], $exception->errors);
        }
    }

    public function test_page_document_keeps_the_wider_page_limit(): void
    {
        $doc = [
            'version' => 2,
            'meta' => ['title' => 'Page', 'slug' => null, 'seo' => ['description' => '']],
            'sections' => [],
        ];

        for ($i = 0; $i < ( DocumentNormalizer::MAX_ZONE_SECTIONS + 1 ); $i++) {
            $doc = DraftOps::addSection($doc, 'rich-text', ['content' => '<p>x</p>'], 1);
        }

        self::assertCount(26, $doc['sections'], 'лимит зоны не должен ужимать страницу');
        self::assertSame(DocumentNormalizer::MAX_SECTIONS, DraftOps::roomOf($doc));
    }
}
