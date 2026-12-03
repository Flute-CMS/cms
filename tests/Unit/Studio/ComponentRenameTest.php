<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Cycle\Database\DatabaseInterface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Components\ComponentSection;
use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Components\ComponentUsage;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideLint;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideStore;
use Flute\Core\Modules\Studio\Overrides\VariantUsage;
use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Wire\StudioBlocksSurface;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;

final class ComponentRenameTest extends FluteTestCase
{
    private DatabaseInterface $db;

    private SiteLayers $layers;

    private StudioBlocksSurface $surface;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = SiteDatabase::make();
        $this->db->execute(
            "CREATE TABLE section_zones (key VARCHAR(64) NOT NULL DEFAULT '', draft TEXT NOT NULL, published TEXT NULL)",
        );
        $this->layers = new SiteLayers($this->db, new LayerJournal(false));
        $registry = new SectionRegistry();
        $this->surface = new StudioBlocksSurface(
            new BlockOverrideStore($this->layers, $registry, new VariantUsage($this->db)),
            new BlockOverrideRenderer(static fn(): array => []),
            new BlockOverrideLint($registry),
            new ComponentStore($this->layers),
            new ComponentUsage($this->db, $this->layers),
        );
        $this->layers->write(
            ComponentStore::LAYER,
            [
                'hero-carbon' => [
                    'label' => 'Hero Carbon',
                    'html' => '<div>{{title}}</div>',
                    'css' => '',
                    'fields' => [],
                ],
                'partner-row' => ['label' => 'Партнёры', 'html' => '<div>{{title}}</div>', 'css' => '', 'fields' => []],
            ],
            0,
        );
    }

    public function test_rename_changes_only_the_label(): void
    {
        $answer = $this->answer($this->act('component-rename', [
            'key' => 'hero-carbon',
            'label' => '  Тёмный баннер ',
            'revision' => 1,
        ]));
        $draft = (array) $this->layers->get(ComponentStore::LAYER)['draft'];

        self::assertSame('saved', $answer['status']);
        self::assertSame('Тёмный баннер', $answer['label']);
        self::assertSame(2, $answer['revision']);
        self::assertSame('Тёмный баннер', $draft['hero-carbon']['label']);
        self::assertSame('<div>{{title}}</div>', $draft['hero-carbon']['html']);
    }

    public function test_an_empty_name_or_an_unknown_key_is_invalid_and_writes_nothing(): void
    {
        self::assertSame(
            'label',
            $this->answer($this->act('component-rename', [
                'key' => 'hero-carbon',
                'label' => '  ',
                'revision' => 1,
            ]))['reason'],
        );
        self::assertSame(
            'missing',
            $this->answer($this->act('component-remove', ['key' => 'nope', 'revision' => 1]))['reason'],
        );
        self::assertSame(1, $this->layers->get(ComponentStore::LAYER)['revision']);
    }

    public function test_a_stale_revision_is_refused(): void
    {
        self::assertSame(
            'stale',
            $this->answer($this->act('component-rename', [
                'key' => 'hero-carbon',
                'label' => 'X',
                'revision' => 0,
            ]))['status'],
        );
    }

    public function test_remove_is_refused_with_the_count_of_places_that_use_it(): void
    {
        $doc = static fn(string $key): string => (string) json_encode([
            'sections' => [
                [
                    'id' => 'a',
                    'type' => 'layout.row',
                    'children' => [
                        ['id' => 'b', 'type' => ComponentSection::KEY, 'settings' => ['component' => $key]],
                    ],
                ],
            ],
        ]);
        $this->db
            ->insert('section_pages')
            ->values(['name' => 'Главная', 'draft' => $doc('hero-carbon'), 'published' => null])
            ->run();
        $this->db
            ->insert('section_pages')
            ->values(['name' => 'Магазин', 'draft' => '{}', 'published' => $doc('hero-carbon')])
            ->run();
        $this->db
            ->insert('section_zones')
            ->values(['key' => 'shell.footer', 'draft' => $doc('partner-row')])
            ->run();

        $answer = $this->answer($this->act('component-remove', ['key' => 'hero-carbon', 'revision' => 1]));

        self::assertSame('refused', $answer['status']);
        self::assertSame(2, $answer['places']);
        self::assertArrayHasKey('hero-carbon', (array) $this->layers->get(ComponentStore::LAYER)['draft']);
    }

    public function test_remove_of_an_unused_component_drops_it_from_the_draft(): void
    {
        $answer = $this->answer($this->act('component-remove', ['key' => 'hero-carbon', 'revision' => 1]));

        self::assertSame('saved', $answer['status']);
        self::assertSame(['partner-row'], array_keys((array) $this->layers->get(ComponentStore::LAYER)['draft']));
    }

    public function test_list_names_every_draft_component(): void
    {
        self::assertSame(
            ['hero-carbon' => 'Hero Carbon', 'partner-row' => 'Партнёры'],
            $this->answer($this->act('list', []))['labels'],
        );
    }

    public function test_both_actions_need_the_css_right(): void
    {
        $ctx = new PageContext([], [], static fn(array $asked): bool => array_diff($asked, ['sections.edit']) === []);

        foreach (['list', 'component-rename', 'component-remove'] as $action) {
            self::assertFalse((bool) $this->surface->actions($ctx)->get($action)?->isAuthorized($ctx), $action);
        }
    }

    private function act(string $action, array $input): ActionResult
    {
        $ctx = new PageContext(
            $input,
            [],
            static fn(array $asked): bool => array_diff($asked, ['sections.css']) === [],
        );
        $descriptor = $this->surface->actions($ctx)->get($action);

        self::assertNotNull($descriptor, $action);
        self::assertTrue($descriptor->isAuthorized($ctx), $action . ' not authorized');

        return $descriptor->run($ctx, static fn(): never => throw new \LogicException());
    }

    private function answer(ActionResult $result): array
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === StudioBlocksSurface::EVENT_COMPONENT) {
                return (array) $operation['payload'];
            }
        }

        self::fail('no component event');
    }
}
