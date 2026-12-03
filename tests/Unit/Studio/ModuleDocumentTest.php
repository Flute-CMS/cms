<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\ModuleBlocks;
use Flute\Core\Modules\Sections\Sections\ModuleDocuments;
use Flute\Core\Modules\Sections\Sections\ModuleZones;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Tests\Support\FluteTestCase;

final class MainFixtureSection extends Section
{
    public static function key(): string
    {
        return 'stats.board';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('l', 'i', 'module', DataPolicy::none(), true);
    }

    public static function fields(): array
    {
        return [Field::text('title')->max(20)];
    }

    public static function view(): string
    {
        return 'x::main';
    }
}

final class OutwardFixtureSection extends Section
{
    public static function key(): string
    {
        return 'stats.card';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('l', 'i', 'game', DataPolicy::none());
    }

    public static function fields(): array
    {
        return [Field::text('title')->max(20)];
    }

    public static function view(): string
    {
        return 'x::card';
    }
}

final class ModuleDocumentTest extends FluteTestCase
{
    private const OWNER = 'stats';

    private const PAGES = ['stats::index'];

    private const BODIES = ['stats::body.index'];

    protected function setUp(): void
    {
        parent::setUp();

        // Static registries shared with other tests: claim them per test.
        self::registry();
    }

    private static ?ZoneRegistry $zones = null;

    private static function registry(): SectionRegistry
    {
        $registry = new SectionRegistry();
        $registry->register(HeroSection::class);
        ModuleBlocks::register('stats.board', MainFixtureSection::class, $registry);
        ModuleBlocks::register('stats.card', OutwardFixtureSection::class, $registry);
        self::$zones = new ZoneRegistry();
        ModuleDocuments::register(self::OWNER, MainFixtureSection::class, self::PAGES, self::BODIES, self::$zones);

        return $registry;
    }

    private static function document(array $sections): array
    {
        return ( new DocumentNormalizer(self::registry()) )->normalizeZone([
            'version' => 2,
            'sections' => $sections,
        ]);
    }

    private static function seeded(): array
    {
        $doc = self::document((array) ModuleDocuments::seed(self::OWNER)['sections']);
        $doc = DraftOps::addSection($doc, 'hero', [], 1);

        return $doc;
    }

    private static function idOfMain(array $doc): string
    {
        return (string) $doc['sections'][0]['id'];
    }

    private static function resolverOf(array $map): callable
    {
        return static fn(string $view): string => $map[$view] ?? $view;
    }

    public function test_main_block_is_marked_system_and_never_offered_in_the_palette(): void
    {
        $registry = self::registry();

        self::assertTrue($registry->has('stats.board'), 'главный блок модуля должен быть в реестре секций');
        self::assertTrue($registry->has('stats.card'), 'блок модуля наружу должен быть в реестре секций');
        self::assertSame(
            ['stats.board' => MainFixtureSection::class, 'stats.card' => OutwardFixtureSection::class],
            ModuleBlocks::of(self::OWNER),
        );

        self::assertFalse(BlockCatalog::offered(MainFixtureSection::class), 'главный блок не предлагается в палитре');
        self::assertTrue(BlockCatalog::offered(OutwardFixtureSection::class), 'блок наружу доступен в палитре');
        self::assertTrue(BlockCatalog::offered(HeroSection::class));
    }

    public function test_normalizer_stamps_the_system_flag_and_refuses_a_second_main_block(): void
    {
        $doc = self::document([
            ['id' => 'm_1', 'type' => 'stats.board'],
            ['id' => 'b_1', 'type' => 'stats.card'],
        ]);

        self::assertTrue($doc['sections'][0]['system'], 'главный блок помечается system при нормализации');
        self::assertArrayNotHasKey('system', $doc['sections'][1], 'обычный блок не получает флаг');

        $forged = self::document([['id' => 'x_1', 'type' => 'ghost.block', 'system' => true]]);
        self::assertArrayNotHasKey(
            'system',
            $forged['sections'][0],
            'подделанный флаг у неизвестного типа не делает блок неудаляемым',
        );

        try {
            self::document([
                ['id' => 'm_1', 'type' => 'stats.board'],
                ['id' => 'm_2', 'type' => 'stats.board'],
            ]);
            self::fail('второй главный блок в документе должен быть отклонён');
        } catch (SectionDocumentException $exception) {
            self::assertSame(['sections' => 'duplicate'], $exception->errors);
        }
    }

    public function test_main_block_cannot_be_removed_duplicated_or_hidden(): void
    {
        $doc = self::seeded();
        $main = self::idOfMain($doc);

        foreach (['removeSection', 'duplicateSection', 'toggleSection'] as $op) {
            try {
                DraftOps::{$op}($doc, $main);
                self::fail("операция {$op} над главным блоком должна быть отклонена");
            } catch (SectionDocumentException $exception) {
                self::assertSame(['section' => 'locked'], $exception->errors, $op);
            }
        }

        $ordinary = (string) $doc['sections'][1]['id'];
        self::assertCount(1, DraftOps::removeSection($doc, $ordinary)['sections'], 'обычный блок удаляется');
        self::assertCount(3, DraftOps::duplicateSection($doc, $ordinary)['sections'], 'обычный блок дублируется');
    }

    public function test_main_block_survives_a_whole_document_replacement(): void
    {
        $doc = self::seeded();
        $withoutMain = ['sections' => [$doc['sections'][1]]];

        try {
            DraftOps::assertSystemIntact($doc, $withoutMain);
            self::fail('замена документа не может выбросить главный блок');
        } catch (SectionDocumentException $exception) {
            self::assertSame(['section' => 'locked'], $exception->errors);
        }

        DraftOps::assertSystemIntact($doc, ['sections' => array_reverse($doc['sections'])]);
        self::assertSame(
            self::idOfMain($doc),
            (string) DraftOps::moveSection($doc, self::idOfMain($doc), 5)['sections'][1]['id'],
            'главный блок двигается внутри документа и остаётся в нём',
        );
    }

    public function test_seed_holds_exactly_the_main_block_and_is_stable(): void
    {
        $seed = (array) ModuleDocuments::seed(self::OWNER);

        self::assertSame(DocumentNormalizer::VERSION, $seed['version']);
        self::assertCount(1, $seed['sections']);
        self::assertSame('stats.board', $seed['sections'][0]['type']);
        self::assertTrue($seed['sections'][0]['system']);
        self::assertSame($seed, ModuleDocuments::seed(self::OWNER), 'идентификатор главного блока детерминирован');
        self::assertSame($seed, ModuleDocuments::seedOf('stats.page'));
        self::assertNull(ModuleDocuments::seedOf('stats.above'), 'обычная зона не документ модуля');
    }

    public function test_registering_a_module_document_declares_its_zone_at_once(): void
    {
        self::registry();

        self::assertTrue(
            self::$zones->has('stats.page'),
            'a module boots after Sections: register() must declare the zone itself',
        );
        self::assertSame('stats', self::$zones->get('stats.page')['owner']);
        self::assertSame('sections.zones.owners.stats', self::$zones->get('stats.page')['label']);
        self::assertTrue(ModuleDocuments::isDocument('stats.page'));
        self::assertFalse(ModuleDocuments::isDocument('stats.above'));
        self::assertSame('sections.zones.owners.stats', ModuleDocuments::label('stats.page'));
    }

    public function test_theme_replacement_keeps_or_degrades_the_module(): void
    {
        self::registry();

        $plain = ModuleDocuments::status(self::OWNER, self::resolverOf([]));
        self::assertSame(ModuleDocuments::STATE_OK, $plain['state'], 'без замен модуль едет документом');
        self::assertTrue(ModuleDocuments::enabled(self::OWNER, self::resolverOf([])));

        $replacedPage = self::resolverOf(['stats::index' => 'flute::stats.index']);
        $degraded = ModuleDocuments::status(self::OWNER, $replacedPage);
        self::assertSame(ModuleDocuments::STATE_DEGRADED, $degraded['state']);
        self::assertSame(['stats::index'], $degraded['replaced']);
        self::assertSame(['stats::body.index'], $degraded['missing']);
        self::assertFalse(
            ModuleDocuments::enabled(self::OWNER, $replacedPage),
            'подменённое вью не подменяется молча своим',
        );

        $honoured = self::resolverOf([
            'stats::index' => 'flute::stats.index',
            'stats::body.index' => 'flute::stats.body',
        ]);
        self::assertSame(ModuleDocuments::STATE_OK, ModuleDocuments::status(self::OWNER, $honoured)['state']);
        self::assertTrue(
            ModuleDocuments::enabled(self::OWNER, $honoured),
            'тема выполнила контракт — документ включён',
        );

        self::assertSame(ModuleDocuments::STATE_OFF, ModuleDocuments::status('news', self::resolverOf([]))['state']);
    }

    public function test_outward_block_keeps_the_surface_axes(): void
    {
        $axes = OutwardFixtureSection::axes();

        self::assertContains(AxisSchema::SURFACE, $axes);
        self::assertContains(AxisSchema::RADIUS, $axes);
    }

    public function test_document_of_an_unregistered_owner_registers_it(): void
    {
        $zones = new ZoneRegistry();
        ModuleDocuments::register('tracker', MainFixtureSection::class, self::PAGES, self::BODIES, $zones);

        self::assertTrue($zones->has('tracker.page'));
        self::assertTrue($zones->has('tracker.above'), 'владелец документа получает и зоны над/под страницей');
        self::assertSame('sections.zones.owners.tracker', ModuleDocuments::label('tracker.page'));

        ModuleZones::register('tracker', 'tracker.title', $zones);
        self::assertSame('tracker.title', ModuleDocuments::label('tracker.page'));
    }
}
