<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Recipe\RecipeResolver;
use Flute\Core\Modules\Sections\Recipe\RecipeSchema;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Catalog\FeatureCardsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\Catalog\RowSection;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Support\VisibilityActor;
use Flute\Tests\Support\FluteTestCase;

final class DocumentOverridesTest extends FluteTestCase
{
    private function normalizer(): DocumentNormalizer
    {
        $registry = new SectionRegistry();
        $registry->register(HeroSection::class);
        $registry->register(FeatureCardsSection::class);
        $registry->register(RowSection::class);

        return new DocumentNormalizer($registry);
    }

    private function doc(array $sections): array
    {
        return [
            'version' => DocumentNormalizer::VERSION,
            'meta' => ['title' => 'Т', 'slug' => 'home', 'seo' => ['description' => '']],
            'sections' => $sections,
        ];
    }

    private function hero(array $extra = []): array
    {
        return $extra
        + [
            'id' => 's_hero0001',
            'type' => 'hero',
            'variant' => 'default',
            'settings' => ['title' => 'Заголовок', 'image' => 'assets/x.png'],
        ];
    }

    private static function actor(
        bool $loggedIn = false,
        array $roles = [],
        string $device = VisibilityActor::DESKTOP,
        ?string $now = null,
    ): VisibilityActor {
        return new VisibilityActor($loggedIn, $roles, $device, $now === null ? null : new \DateTimeImmutable($now));
    }

    public function test_look_is_stored_as_delta_and_merges_over_preset_and_defaults(): void
    {
        $clean = $this->normalizer()->normalize($this->doc([
            $this->hero([
                'preset' => ['key' => 'hero.split-warm', 'version' => '1.2.0'],
                'overrides' => ['style' => ['titleScale' => 'xl'], 'layout' => ['align' => 'center']],
            ]),
        ]));

        $entry = $clean['sections'][0];

        self::assertSame(['key' => 'hero.split-warm', 'version' => '1.2.0'], $entry['preset']);
        self::assertSame(
            ['layout' => ['align' => 'center'], 'style' => ['titleScale' => 'xl']],
            $entry['overrides'],
            'хранится только дельта, копии пресета в документе нет',
        );

        $presetValues = ['layout' => ['media' => 'side', 'align' => 'start'], 'style' => ['titleScale' => 'l']];
        $values = RecipeResolver::values($entry, HeroSection::axes(), $presetValues);

        self::assertSame('xl', $values['titleScale'], 'overrides бьёт пресет');
        self::assertSame('side', $values['media'], 'ось из пресета доезжает до финального вида');
        self::assertSame('center', $values['align'], 'overrides бьёт пресет и на второй оси');
        self::assertSame(AxisSchema::defaultOf(AxisSchema::RHYTHM), $values['rhythm'], 'нетронутая ось = дефолт блока');
    }

    public function test_unknown_axis_and_value_never_reach_the_document(): void
    {
        $clean = $this->normalizer()->normalize($this->doc([
            $this->hero([
                'preset' => ['key' => 'юникод и пробел', 'version' => 'nope'],
                'overrides' => [
                    'style' => ['titleScale' => 'gigantic', 'glow' => 'on'],
                    'layout' => ['width' => 'wide'],
                ],
            ]),
        ]));

        $entry = $clean['sections'][0];

        self::assertArrayNotHasKey('preset', $entry, 'битый ключ пресета не сохраняется');
        self::assertSame(['layout' => ['width' => 'wide']], $entry['overrides']);
    }

    public function test_preset_version_falls_back_to_zero_not_to_silence(): void
    {
        self::assertSame(
            ['key' => 'hero.split-warm', 'version' => RecipeSchema::VERSION_ZERO],
            RecipeSchema::preset(['key' => 'hero.split-warm']),
        );
    }

    public function test_reset_of_an_axis_deletes_the_key_instead_of_freezing_the_value(): void
    {
        $doc = $this->doc([
            $this->hero([
                'id' => 's_hero0001',
                'overrides' => ['style' => ['titleScale' => 'xl', 'surface' => 'soft']],
            ]),
        ]);

        $doc = DraftOps::resetAxis($doc, 's_hero0001', AxisSchema::TITLE_SCALE);
        self::assertSame(['style' => ['surface' => 'soft']], $doc['sections'][0]['overrides']);

        $doc = DraftOps::resetAxis($doc, 's_hero0001', AxisSchema::SURFACE);
        self::assertArrayNotHasKey(
            'overrides',
            $doc['sections'][0],
            'пустая дельта уходит целиком, а не остаётся копией пресета',
        );

        $doc = DraftOps::setAxis($doc, 's_hero0001', AxisSchema::WIDTH, 'wide');
        self::assertSame(['layout' => ['width' => 'wide']], $doc['sections'][0]['overrides']);

        $this->expectException(SectionDocumentException::class);
        DraftOps::setAxis($doc, 's_hero0001', AxisSchema::WIDTH, 'gigantic');
    }

    public function test_version_1_block_with_flat_style_is_read_as_overrides_without_moving_the_site(): void
    {
        $legacy = [
            'version' => 1,
            'meta' => ['title' => 'Т', 'slug' => 'home', 'seo' => ['description' => '']],
            'sections' => [
                $this->hero([
                    'layout' => ['width' => 'wide', 'media' => 'side'],
                    'style' => ['surface' => 'soft'],
                ]),
            ],
        ];

        $clean = $this->normalizer()->normalize($legacy);
        $entry = $clean['sections'][0];

        self::assertSame(DocumentNormalizer::VERSION, $clean['version'], 'апгрейд пишется при первой правке');
        self::assertArrayNotHasKey('preset', $entry, 'у старого блока пресета нет — вся накрутка в overrides');
        self::assertSame(
            ['layout' => ['width' => 'wide', 'media' => 'side'], 'style' => ['surface' => 'soft']],
            $entry['overrides'],
        );

        $before = AxisSchema::resolve(
            ['width' => 'wide', 'media' => 'side', 'surface' => 'soft'],
            HeroSection::axes(),
            $entry['settings'],
        );
        self::assertSame($before, RecipeResolver::values($entry, HeroSection::axes()), 'вид сайта не меняется');
        self::assertSame($clean, $this->normalizer()->normalize($clean), 'повторная нормализация идемпотентна');
    }

    public function test_visibility_gates_any_block_on_every_dimension(): void
    {
        $ctx = new SectionContext();
        $entry = static fn(array $rules): array => ['id' => 's_a', 'visibility' => $rules];

        self::assertFalse(
            SectionRenderer::visible($entry(['auth' => 'guest']), $ctx, self::actor(true)),
            'guest-блок скрыт от авторизованного',
        );
        self::assertTrue(SectionRenderer::visible($entry(['auth' => 'guest']), $ctx, self::actor()));

        self::assertFalse(SectionRenderer::visible($entry(['auth' => 'auth']), $ctx, self::actor()));
        self::assertTrue(SectionRenderer::visible($entry(['auth' => 'auth']), $ctx, self::actor(true)));

        self::assertFalse(SectionRenderer::visible($entry(['roles' => [3]]), $ctx, self::actor(true, [2])));
        self::assertTrue(SectionRenderer::visible($entry(['roles' => [3]]), $ctx, self::actor(true, [2, 3])));

        $mobile = $entry(['device' => 'mobile']);
        self::assertFalse(SectionRenderer::visible($mobile, $ctx, self::actor()));
        self::assertTrue(SectionRenderer::visible($mobile, $ctx, self::actor(false, [], VisibilityActor::MOBILE)));

        $window = $entry(['from' => '2026-08-01T00:00:00+00:00', 'to' => '2026-09-01T00:00:00+00:00']);
        self::assertFalse(SectionRenderer::visible($window, $ctx, self::actor(now: '2026-07-30T12:00:00+00:00')));
        self::assertTrue(SectionRenderer::visible($window, $ctx, self::actor(now: '2026-08-15T12:00:00+00:00')));
        self::assertFalse(SectionRenderer::visible($window, $ctx, self::actor(now: '2026-09-02T12:00:00+00:00')));

        self::assertTrue(
            SectionRenderer::visible($window, new SectionContext(SectionContext::MODE_PREVIEW), self::actor()),
            'в режиме правки блок виден владельцу всегда',
        );
    }

    public function test_visibility_survives_normalization_in_the_documented_shape(): void
    {
        $clean = $this->normalizer()->normalize($this->doc([
            $this->hero([
                'visibility' => ['auth' => 'guest', 'roles' => ['3', 3, 'x'], 'device' => 'mobile', 'to' => 'мусор'],
            ]),
        ]));

        self::assertSame(
            ['auth' => 'guest', 'roles' => [3], 'device' => 'mobile', 'from' => null, 'to' => null],
            $clean['sections'][0]['visibility'],
        );
    }

    public function test_limits_hold_on_blocks_slots_and_repeatable_items(): void
    {
        $sections = [];
        for ($i = 0; $i < DocumentNormalizer::MAX_SECTIONS; $i++) {
            $sections[] = $this->hero(['id' => 's_h' . $i]);
        }
        $full = $this->doc($sections);

        try {
            DraftOps::addSection($full, 'hero', [], 1);
            self::fail('51-й блок должен быть отбит DraftOps, а не только UI');
        } catch (SectionDocumentException $e) {
            self::assertSame('too_many', $e->errors['sections']);
        }

        try {
            DraftOps::duplicateSection($full, 's_h0');
            self::fail('дубликат сверх лимита должен быть отбит');
        } catch (SectionDocumentException $e) {
            self::assertSame('too_many', $e->errors['sections']);
        }

        $row = $this->doc([$this->row(['id' => 's_row00001'])]);
        $row = DraftOps::addSection($row, 'hero', [], 1, null, [], 's_row00001');
        $row = DraftOps::addSection($row, 'hero', [], 1, null, [], 's_row00001');
        self::assertCount(2, $row['sections'][0]['children']);

        // класс объявляет свой потолок детей — его держит нормализатор, у DraftOps реестра нет
        $over = $this->doc([
            $this->row([
                'id' => 's_row00001',
                'children' => array_map(fn(int $i): array => $this->hero(['id' => 's_c' . $i]), range(1, 5)),
            ]),
        ]);

        try {
            $this->normalizer()->normalize($over);
            self::fail('пятая колонка в ряду должна быть отбита');
        } catch (SectionDocumentException $e) {
            self::assertSame('too_many', $e->errors['sections.0.children']);
        }

        try {
            DraftOps::applySettings($row, 's_row00001', ['cards' => array_fill(0, 51, ['title' => 'x'])]);
            self::fail('51 повторяемый элемент должен быть отбит');
        } catch (SectionDocumentException $e) {
            self::assertSame('too_many', $e->errors['settings.cards']);
        }
    }

    public function test_tree_is_normalized_with_depth_accepts_and_unique_ids(): void
    {
        $normalizer = $this->normalizer();

        $clean = $normalizer->normalize($this->doc([
            $this->row([
                'id' => 's_row00001',
                'settings' => ['ratio' => '60-40'],
                'children' => [
                    $this->hero(['id' => 's_kid00001', 'overrides' => ['layout' => ['width' => 'narrow']]]),
                    $this->hero(['id' => 's_kid00002']),
                ],
            ]),
        ]));

        $entry = $clean['sections'][0];
        self::assertSame('60-40', $entry['settings']['ratio']);
        self::assertCount(2, $entry['children']);
        self::assertSame(['layout' => ['width' => 'narrow']], $entry['children'][0]['overrides']);

        try {
            $normalizer->normalize($this->doc([
                $this->hero(['id' => 's_leaf0001', 'children' => [$this->hero(['id' => 's_kid00001'])]]),
            ]));
            self::fail('лист с детьми — ошибка, а не тихая потеря');
        } catch (SectionDocumentException $e) {
            self::assertSame('nested', $e->errors['sections.0.children']);
        }

        try {
            $normalizer->normalize($this->doc([
                $this->row([
                    'id' => 's_r1',
                    'children' => [
                        $this->row([
                            'id' => 's_r2',
                            'children' => [
                                $this->row([
                                    'id' => 's_r3',
                                    'children' => [
                                        $this->row([
                                            'id' => 's_r4',
                                            'children' => [$this->hero(['id' => 's_kid00001'])],
                                        ]),
                                    ],
                                ]),
                            ],
                        ]),
                    ],
                ]),
            ]));
            self::fail('глубже MAX_DEPTH документ принимать не должен');
        } catch (SectionDocumentException $e) {
            self::assertSame('too_deep', $e->errors['sections.0.children.0.children.0.children.0.children']);
        }

        try {
            $normalizer->normalize($this->doc([
                $this->row([
                    'id' => 's_row00001',
                    'children' => [$this->hero(['id' => 's_a']), $this->hero(['id' => 's_a'])],
                ]),
            ]));
            self::fail('id ребёнка уникален в пределах документа');
        } catch (SectionDocumentException $e) {
            self::assertSame('duplicate', $e->errors['sections.0.children.1.id']);
        }
    }

    public function test_move_into_own_subtree_is_rejected(): void
    {
        $doc = $this->doc([
            $this->row(['id' => 's_row00001', 'children' => [$this->row(['id' => 's_row00002'])]]),
        ]);

        try {
            DraftOps::moveSection($doc, 's_row00001', 0, 's_row00002');
            self::fail('перенос узла внутрь собственного поддерева отрывает ветку от документа');
        } catch (SectionDocumentException $e) {
            self::assertSame('cycle', $e->errors['section']);
        }

        $moved = DraftOps::moveSection($doc, 's_row00002', 0);
        self::assertCount(2, $moved['sections']);
        self::assertSame('s_row00002', $moved['sections'][0]['id']);
        self::assertSame([], TreePath::childrenOf($moved['sections'][1]));
    }

    public function test_permissive_rules_are_stored_as_no_rules_at_all(): void
    {
        $doc = $this->doc([$this->hero(['visibility' => ['auth' => 'guest']])]);

        $gated = DraftOps::setVisibility($doc, 's_hero0001', ['auth' => 'auth', 'device' => 'mobile']);
        self::assertSame('auth', $gated['sections'][0]['visibility']['auth']);

        $opened = DraftOps::setVisibility($gated, 's_hero0001', ['auth' => 'all', 'device' => 'all']);
        self::assertArrayNotHasKey(
            'visibility',
            $opened['sections'][0],
            '«видно всем» — это отсутствие правил, иначе блок навсегда числится изменённым',
        );
    }

    public function test_page_address_can_be_cleared_and_not_only_replaced(): void
    {
        $doc = $this->doc([]);

        $named = DraftOps::updateMeta($doc, ['title' => 'Правила']);
        self::assertSame('home', $named['meta']['slug'], 'без ключа slug адрес не трогаем');

        $dropped = DraftOps::updateMeta($named, ['slug' => null]);
        self::assertNull($dropped['meta']['slug']);
        self::assertSame('Правила', $dropped['meta']['title']);
    }

    private function row(array $extra = []): array
    {
        return $extra
        + [
            'id' => 's_row00001',
            'type' => 'layout.row',
            'variant' => 'default',
            'settings' => [],
        ];
    }
}
