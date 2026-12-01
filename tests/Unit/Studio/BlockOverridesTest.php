<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideStore;
use Flute\Core\Modules\Studio\Overrides\VariantUsage;
use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\Sections\TemplateProbeSection;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;

final class BlockOverridesTest extends FluteTestCase
{
    private SiteLayers $layers;
    private BlockOverrideStore $store;
    private array $used = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->layers = new SiteLayers(SiteDatabase::make(), new LayerJournal(false));
        $registry = new SectionRegistry();
        $registry->register(TemplateProbeSection::class);
        $usage = new class($this) extends VariantUsage {
            public function __construct(
                private BlockOverridesTest $t,
            ) {
            }

            public function pages(string $type, string $variant): array
            {
                return $this->t->usedOn($type, $variant);
            }
        };
        $this->store = new BlockOverrideStore($this->layers, $registry, $usage);
    }

    public function usedOn(string $type, string $variant): array
    {
        return $this->used[$type . '@' . $variant] ?? [];
    }

    public function test_save_writes_draft_and_sanitizes(): void
    {
        $this->store->save(
            'probe.tpl',
            '<p data-probe onclick="x()">{{title}}</p><script>1</script>',
            '& { color: var(--accent); }',
        );

        $saved = $this->store->get('probe.tpl');
        self::assertSame('<p data-probe>{{title}}</p>', $saved['template']);
        self::assertStringContainsString('var(--accent)', $saved['css']);
        self::assertNull($this->layers->get('blocks')['published']);
    }

    public function test_invalid_css_is_refused_with_reason_and_nothing_is_written(): void
    {
        $before = $this->layers->get('blocks')['revision'];

        try {
            $this->store->save('probe.tpl', '<p data-probe>x</p>', '@import url(https://evil.example/x.css);');
            self::fail('invalid css was accepted');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('css refused: forbidden', $e->getMessage());
        }

        self::assertSame($before, $this->layers->get('blocks')['revision']);
        self::assertNull($this->store->get('probe.tpl'));
    }

    public function test_entries_skip_keys_that_fail_the_key_pattern(): void
    {
        $entry = ['template' => '<p data-probe>x</p>', 'css' => '& { color: red; }', 'label' => ''];
        $renderer = new BlockOverrideRenderer(static fn(): array => [
            'probe.tpl@x{}</style><script>alert(1)</script>' => $entry,
            'probe.tpl' => $entry,
        ]);

        self::assertSame(
            ['probe.tpl'],
            array_keys(BlockOverrideRenderer::entries([
                'probe.tpl@x{}</style><script>alert(1)</script>' => $entry,
                'probe.tpl' => $entry,
            ])),
        );
        self::assertStringNotContainsString('<script>', $renderer->styles('probe.tpl'));
    }

    public function test_restore_revalidates_every_entry_like_a_save(): void
    {
        $this->store->restore([
            'probe.tpl' => [
                'template' => '<p data-probe>{{title}}</p><script>alert(1)</script>',
                'css' => 'a::after { content: "</style><script>x</script>"; }',
                'label' => '',
            ],
            'probe.tpl@neo' => ['template' => '<p>no hook</p>', 'css' => '', 'label' => ''],
            'nope.block' => ['template' => '<p>x</p>', 'css' => '', 'label' => ''],
        ], 0);

        $draft = $this->layers->get('blocks')['draft'];
        self::assertSame(['probe.tpl'], array_keys($draft));
        self::assertSame('<p data-probe>{{title}}</p>', $draft['probe.tpl']['template']);
        self::assertStringNotContainsString('</style>', $draft['probe.tpl']['css']);
    }

    public function test_restore_refuses_to_drop_a_used_draft_fork(): void
    {
        $this->store->save('probe.tpl@neo', '<p data-probe>{{title}}</p>', '', 'Neo');
        $this->used['probe.tpl@neo'] = ['Главная'];

        try {
            $this->store->restore([], $this->store->revision());
            self::fail('a used fork was dropped');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Главная', $e->getMessage());
        }

        self::assertNotNull($this->store->get('probe.tpl@neo'));
        $this->expectExceptionMessage('Главная');
        $this->store->assertDiscardable();
    }

    public function test_contract_hook_is_required(): void
    {
        $this->expectExceptionMessage('[data-probe]');
        $this->store->save('probe.tpl', '<p>{{title}}</p>');
    }

    public function test_unknown_type_and_bad_key_are_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->store->save('nope.block', '<p>x</p>');
    }

    public function test_fork_cannot_take_a_built_in_variant_name(): void
    {
        $this->expectExceptionMessage('use the key "probe.tpl"');
        $this->store->save('probe.tpl@default', '<p data-probe>x</p>');
    }

    public function test_reset_of_used_variant_is_refused(): void
    {
        $this->store->save('probe.tpl@neo', '<p data-probe>{{title}}</p>', '', 'Neo');
        $this->used['probe.tpl@neo'] = ['Главная'];

        $this->expectExceptionMessage('Главная');
        $this->store->reset('probe.tpl@neo');
    }

    public function test_render_resanitizes_stored_template(): void
    {
        $this->layers->write(
            'blocks',
            ['probe.tpl' => [
                'template' => '<p data-probe>{{title}}</p><script>x</script>',
                'css' => '',
                'label' => '',
            ]],
            0,
        );
        $renderer = new BlockOverrideRenderer(fn(): array => $this->layers->get('blocks')['draft']);

        $html = $renderer->render('probe.tpl', 'default', ['title' => 'Hi'], [], TemplateProbeSection::contract());

        self::assertSame('<p data-probe>Hi</p>', $html);
    }

    public function test_variant_fork_wins_over_type_override(): void
    {
        $this->store->save('probe.tpl', '<p data-probe>type</p>');
        $this->store->save('probe.tpl@neo', '<p data-probe>neo</p>', '', 'Neo');
        $renderer = new BlockOverrideRenderer(fn(): array => $this->layers->get('blocks')['draft']);

        self::assertSame('<p data-probe>neo</p>', $renderer->render(
            'probe.tpl',
            'neo',
            [],
            [],
            TemplateProbeSection::contract(),
        ));
        self::assertSame('<p data-probe>type</p>', $renderer->render(
            'probe.tpl',
            'default',
            [],
            [],
            TemplateProbeSection::contract(),
        ));
        self::assertTrue($renderer->knows('probe.tpl', 'neo'));
        self::assertTrue($renderer->covers('probe.tpl', 'neo'));
        self::assertTrue($renderer->covers('probe.tpl', 'other'));
        self::assertFalse($renderer->covers('hero', 'default'));
        self::assertSame(['neo' => 'Neo'], $renderer->variants('probe.tpl'));
    }

    public function test_styles_are_scoped_to_the_block(): void
    {
        $this->store->save('probe.tpl', '<p data-probe>x</p>', '& { color: red; } .a { margin: 0; }');
        $renderer = new BlockOverrideRenderer(fn(): array => $this->layers->get('blocks')['draft']);

        $css = $renderer->styles('probe.tpl');
        self::assertStringContainsString('[data-fs-block="probe.tpl"]', $css);
        self::assertStringStartsWith('<style data-fs-override="probe.tpl">', $css);
    }

    public function test_a_look_outranks_the_base_sheet_and_a_variant_outranks_the_look(): void
    {
        $this->store->save('probe.tpl', '<p data-probe>x</p>', '.a { margin: 0; }');
        $this->store->save('probe.tpl@neo', '<p data-probe>x</p>', '& { color: red; }');
        $renderer = new BlockOverrideRenderer(fn(): array => $this->layers->get('blocks')['draft']);

        $css = $renderer->styles('probe.tpl');
        self::assertStringContainsString('[data-fs-block="probe.tpl"]:not(#fs-0) .a{', $css);
        self::assertStringContainsString('[data-fs-block="probe.tpl"].fs-v-neo:not(#fs-0):not(#fs-0){', $css);
    }

    public function test_a_fresh_save_takes_the_block_out_of_the_base_sheet(): void
    {
        $this->store->save(
            'probe.tpl@neo',
            '<p data-probe class="fs-probe__text">x</p>',
            '.fs-probe__text { margin: 0; }',
            'Neo',
            null,
            true,
        );

        $entry = $this->store->get('probe.tpl@neo');
        self::assertStringContainsString('class="own-probe__text"', $entry['template']);
        self::assertStringContainsString('.own-probe__text', $entry['css']);
    }

    public function test_variant_usage_finds_nested_nodes_in_pages_and_zones(): void
    {
        $db = SiteDatabase::make();
        $db->execute(
            'CREATE TABLE section_zones (id INTEGER PRIMARY KEY AUTOINCREMENT, key VARCHAR(255) NOT NULL, draft TEXT NOT NULL, published TEXT NULL)',
        );
        $nested = json_encode([
            'sections' => [['type' => 'row', 'children' => [['type' => 'probe.tpl', 'variant' => 'neo']]]],
        ]);
        $other = json_encode(['sections' => [['type' => 'hero', 'variant' => 'neo']]]);
        $db->insert('section_pages')->values(['name' => 'Главная', 'draft' => $nested])->run();
        $db->insert('section_pages')->values(['name' => 'Other', 'draft' => $other])->run();
        $db
            ->insert('section_zones')
            ->values(['key' => 'footer.blocks', 'draft' => '{}', 'published' => $nested])
            ->run();

        self::assertSame(['Главная', 'footer.blocks'], ( new VariantUsage($db) )->pages('probe.tpl', 'neo'));
        self::assertSame([], ( new VariantUsage($db) )->pages('probe.tpl', 'old'));
        self::assertSame(
            ['blocks' => 2, 'pages' => ['Главная', 'footer.blocks']],
            ( new VariantUsage($db) )->blocks('probe.tpl'),
        );
        self::assertSame(['blocks' => 0, 'pages' => []], ( new VariantUsage($db) )->blocks('faq'));
    }

    public function test_paint_fills_and_escapes_and_refuses_a_template_without_its_hooks(): void
    {
        $contract = new BlockContract(hooks: ['data-copy']);

        self::assertNull(BlockOverrideRenderer::paint('<p>{{a}}</p>', ['a' => 'x'], [], $contract));

        $html = (string) BlockOverrideRenderer::paint(
            '<button data-copy="{{a}}">{{a}}</button><a href="{{u}}">go</a>',
            ['a' => '<b>', 'u' => 'javascript:alert(1)'],
            [],
            $contract,
        );

        self::assertStringContainsString('data-copy="&lt;b&gt;"', $html);
        self::assertStringContainsString('type="button"', $html);
        self::assertStringNotContainsString('javascript:', $html);
    }

    public function test_template_model_adds_the_variant_flags_after_the_blocks_own_keys(): void
    {
        $model = TemplateProbeSection::templateModel(['title' => 'Hi'], [], 'neo-dark');

        self::assertSame('neo-dark', $model['variant']);
        self::assertSame('1', $model['variant_neo_dark']);
        self::assertSame('Hi', $model['title']);
    }
}
