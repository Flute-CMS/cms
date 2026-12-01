<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire {
    // Namespace-local stand-ins: the unit bootstrap does not load app/Helpers.
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replacements = []): string
        {
            return $replacements === [] ? $key : $key . ' ' . implode(',', array_map('strval', $replacements));
        }

        function trans_choice(string $key, int $count): string
        {
            return $key . '#' . $count;
        }
    }
}

namespace Flute\Tests\Unit\Studio {
    use Flute\Admin\UI\Action\ActionResult;
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
    use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
    use Flute\Core\Modules\Sections\Sections\SectionRegistry;
    use Flute\Core\Modules\Studio\Content\ContentEditor;
    use Flute\Core\Modules\Studio\Frame\FrameSchema;
    use Flute\Core\Modules\Studio\Inserts\InsertStore;
    use Flute\Core\Modules\Studio\Overrides\BlockOverrideStore;
    use Flute\Core\Modules\Studio\Overrides\VariantUsage;
    use Flute\Core\Modules\Studio\Site\LayerJournal;
    use Flute\Core\Modules\Studio\Site\SiteLayers;
    use Flute\Core\Modules\Studio\Site\SitePublisher;
    use Flute\Core\Modules\Studio\Site\SiteView;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
    use Flute\Core\Modules\Studio\Texts\TextOverrides;
    use Flute\Core\Modules\Studio\Wire\StudioSiteSurface;
    use Flute\Core\Modules\Translation\Services\TranslationService;
    use Flute\Core\Theme\ThemeManager;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Support\Sections\TemplateProbeSection;
    use Flute\Tests\Unit\Studio\Site\SiteDatabase;
    use Flute\Tests\Unit\Studio\Skeleton\SkeletonThemes;

    final class StudioSiteSurfaceTest extends FluteTestCase
    {
        private const EDITOR = ['sections.edit', 'sections.theme', 'sections.publish'];

        private SiteLayers $layers;

        private SitePublisher $publisher;

        /** @var list<string> pages the stub VariantUsage reports for every fork */
        private array $used = [];

        protected function setUp(): void
        {
            parent::setUp();

            $db = SiteDatabase::make();
            $this->layers = new SiteLayers($db, new LayerJournal(false));
            $this->publisher = new SitePublisher($db, $this->layers, null, null);
        }

        public function test_surface_is_closed_to_users_without_studio_rights(): void
        {
            self::assertFalse($this->surface()->authorize($this->ctx([], [])));
            self::assertTrue($this->surface()->authorize($this->ctx([], ['sections.edit'])));
        }

        public function test_restore_rewinds_a_layer_to_a_journaled_draft(): void
        {
            $this->layers->write('theme', ['base' => [], 'delta' => ['accent' => '#111']], 0);
            $this->layers->write('theme', ['base' => [], 'delta' => ['accent' => '#222']], 1);

            $state = $this->state($this->act('restore', ['layer' => 'theme', 'to' => 1, 'revision' => 2]));

            self::assertSame('restored', $state['status']);
            self::assertSame(3, $state['revision']);
            self::assertSame(['base' => [], 'delta' => ['accent' => '#111']], $this->layers->get('theme')['draft']);
        }

        public function test_restore_checks_the_right_of_the_layer_it_writes(): void
        {
            $this->layers->write('theme', ['delta' => ['a' => 1]], 0);
            $this->layers->write('css', 'a{color:red}', 0);

            foreach ([['theme', ['sections.edit']], ['css', ['sections.edit', 'sections.theme']]] as [
                $layer,
                $rights,
            ]) {
                $state = $this->state($this->act('restore', ['layer' => $layer, 'to' => 0, 'revision' => 1], $rights));

                self::assertSame('forbidden', $state['status'], $layer);
                self::assertSame(1, $this->layers->get($layer)['revision'], $layer);
            }

            $state = $this->state($this->act(
                'restore',
                ['layer' => 'css', 'to' => 0, 'revision' => 1],
                [
                    'sections.edit',
                    ContentEditor::CSS_PERMISSION,
                ],
            ));
            self::assertSame('restored', $state['status']);
            self::assertSame('', $this->layers->get('css')['draft']);
        }

        public function test_skeleton_restore_needs_css_and_theme_rights(): void
        {
            $themes = new SkeletonThemes(self::createStub(ThemeManager::class));

            try {
                $entry = static fn(string $label): array => [
                    $themes->base => ['template' => '{{&main}}', 'css' => '', 'label' => $label],
                ];
                $this->layers->write(SkeletonStore::LAYER, $entry('one'), 0);
                $this->layers->write(SkeletonStore::LAYER, $entry('two'), 1);
                $input = ['layer' => SkeletonStore::LAYER, 'to' => 1, 'revision' => 2];

                foreach ([
                    ['sections.edit', ContentEditor::CSS_PERMISSION],
                    ['sections.edit', 'sections.theme'],
                ] as $rights) {
                    $state = $this->state($this->act('restore', $input, $rights, $themes->frame));
                    self::assertSame('forbidden', $state['status'], implode(',', $rights));
                }

                self::assertSame(
                    [],
                    StudioSiteSurface::publishable(
                        ['layers' => [SkeletonStore::LAYER => 2], 'pages' => []],
                        static fn(string $right): bool => $right === ContentEditor::CSS_PERMISSION,
                    )['layers'],
                );

                $rights = [ContentEditor::CSS_PERMISSION, 'sections.theme'];
                $state = $this->state($this->act('restore', $input, $rights, $themes->frame));
                self::assertSame('restored', $state['status']);
                self::assertSame($entry('one'), $this->layers->get(SkeletonStore::LAYER)['draft']);
            } finally {
                $themes->cleanup();
            }
        }

        public function test_scripts_layer_is_the_owners_only(): void
        {
            $layer = \Flute\Core\Modules\Studio\Scripts\SiteScript::LAYER;
            $this->layers->write($layer, 'var a = 1;', 0);
            $this->layers->write($layer, 'var a = 2;', 1);
            $input = ['layer' => $layer, 'to' => 1, 'revision' => 2];
            $editor = ['sections.edit', 'sections.theme', 'sections.publish', ContentEditor::CSS_PERMISSION];

            self::assertSame('forbidden', $this->state($this->act('restore', $input, $editor))['status']);
            self::assertSame(
                [],
                StudioSiteSurface::publishable(
                    ['layers' => [$layer => 1], 'pages' => []],
                    static fn(string $right): bool => in_array($right, $editor, true),
                )['layers'],
            );
            self::assertArrayNotHasKey('script', $this->state($this->act('status', ['css' => 1], $editor)));

            $state = $this->state($this->act('restore', $input, ['sections.edit', 'admin.boss']));
            self::assertSame('restored', $state['status']);
            self::assertSame('var a = 1;', $this->layers->get($layer)['draft']);

            // A journal entry that no longer passes the lint is refused, never written raw.
            $this->layers->write($layer, 'document.write("x")', 3);
            $this->layers->write($layer, 'var a = 3;', 4);
            $state = $this->state($this->act(
                'restore',
                ['layer' => $layer, 'to' => 4, 'revision' => 5],
                ['sections.edit', 'admin.boss'],
            ));
            self::assertSame('refused', $state['status']);
            self::assertSame('var a = 3;', $this->layers->get($layer)['draft']);
        }

        public function test_restore_refuses_unknown_layers_lost_snapshots_and_stale_revisions(): void
        {
            $this->layers->write('frame', ['header.sticky' => 'on'], 0);
            $this->layers->write('frame', ['header.sticky' => 'off'], 1);

            self::assertSame(
                'invalid',
                $this->state($this->act('restore', ['layer' => 'users', 'to' => 0, 'revision' => 0]))['status'],
            );
            self::assertSame(
                'gone',
                $this->state($this->act('restore', ['layer' => 'frame', 'to' => 7, 'revision' => 2]))['status'],
            );
            self::assertSame(
                'stale',
                $this->state($this->act('restore', ['layer' => 'frame', 'to' => 1, 'revision' => 1]))['status'],
            );
            self::assertSame(['header.sticky' => 'off'], $this->layers->get('frame')['draft']);
        }

        public function test_site_css_is_a_revisioned_write_not_last_write_wins(): void
        {
            $rights = ['sections.edit', ContentEditor::CSS_PERMISSION];
            $state = $this->state($this->act('css', ['css' => 'a{color:red}', 'revision' => 0], $rights));

            self::assertSame('draft', $state['status']);
            self::assertSame(1, $state['revision']);

            $stale = $this->state($this->act('css', ['css' => 'b{color:blue}', 'revision' => 0], $rights));

            self::assertSame('stale', $stale['status']);
            self::assertSame('a{color:red}', $this->layers->get('css')['draft']);
            self::assertFalse(
                $this
                    ->surface()
                    ->actions($this->ctx([], ['sections.edit']))
                    ->get('css')
                    ?->isAuthorized($this->ctx([], ['sections.edit'])),
            );
        }

        public function test_pending_lists_rows_in_words_and_the_status_counts_them(): void
        {
            $this->layers->write('texts', ['ru' => ['def.a' => 'А', 'def.b' => 'Б']], 0);
            $this->layers->write('css', 'a{}', 0);

            $state = $this->state($this->act('pending', [], [...self::EDITOR, ContentEditor::CSS_PERMISSION]));

            self::assertSame(['layer:texts', 'layer:css'], array_column($state['rows'], 'key'));
            // Without the CSS right the CSS row and its share of the badge are not this editor's to publish.
            $plain = $this->state($this->act('pending', []));
            self::assertSame(['layer:texts'], array_column($plain['rows'], 'key'));
            self::assertSame(2, $plain['count']);
            self::assertSame('studio.site.layers.texts', $state['rows'][0]['label']);
            self::assertSame('studio.site.count.texts#2', $state['rows'][0]['detail']);
            self::assertSame(3, $state['count']);
            self::assertSame('studio.site.status.pending#3', $state['label']);
            self::assertSame(
                [
                    'theme' => 0,
                    'frame' => 0,
                    'inserts' => 0,
                    'texts' => 1,
                    'css' => 1,
                    'components' => 0,
                    'blocks' => 0,
                    'skeleton' => 0,
                    'scripts' => 0,
                ],
                $state['revisions'],
            );
        }

        public function test_publish_takes_only_the_chosen_layers_the_user_may_write(): void
        {
            $this->layers->write('texts', ['ru' => ['def.a' => 'А']], 0);
            $this->layers->write('frame', ['header.sticky' => 'on'], 0);
            $this->layers->write('css', 'a{}', 0);

            self::assertFalse(
                $this
                    ->surface()
                    ->actions($this->ctx([], ['sections.edit']))
                    ->get('publish')
                    ?->isAuthorized($this->ctx([], ['sections.edit'])),
            );

            $state = $this->state($this->act(
                'publish',
                ['layers' => ['texts', 'frame']],
                [
                    'sections.edit',
                    'sections.publish',
                ],
            ));

            self::assertSame('published', $state['status']);
            self::assertSame(
                ['frame', 'css'],
                $this->layers->dirty(),
                'frame needs sections.theme, css was not chosen',
            );
        }

        public function test_publish_also_clears_layers_that_were_undone_back_to_live(): void
        {
            $this->layers->write('theme', ['delta' => ['a' => 1]], 0);
            $this->publisher->publish(null, []);
            $this->layers->write('theme', ['delta' => ['a' => 2]], 1);
            $this->layers->write('theme', ['delta' => ['a' => 1]], 2);
            $this->layers->write('texts', ['ru' => ['def.a' => 'А']], 0);

            $this->act('publish', ['layers' => ['texts']]);

            self::assertSame([], $this->layers->dirty());
        }

        public function test_a_refused_publish_says_so_and_gives_the_reason_in_words(): void
        {
            $this->layers->write(
                'inserts',
                [[
                    'id' => 'ix',
                    'scope' => 'global',
                    'anchor' => ['tag' => 'h6', 'classes' => ['footer__title'], 'root' => '#footer'],
                    'position' => 'after',
                    'enabled' => true,
                    'content' => [['id' => 'n1', 'type' => HtmlSection::KEY, 'settings' => ['code' => '<b>x</b>']]],
                ]],
                0,
            );

            $state = $this->state($this->act('publish', ['layers' => ['inserts']]));

            self::assertSame('refused', $state['status']);
            self::assertSame('sections.studio.errors.unknown', $state['reason']);
            self::assertSame('studio.site.errors.publish_refused sections.studio.errors.unknown', $state['message']);
        }

        public function test_restore_and_discard_refuse_to_drop_a_fork_in_use_and_name_the_pages(): void
        {
            $entry = ['template' => '<p data-probe>x</p>', 'css' => '', 'label' => 'Neo'];
            $this->layers->write('blocks', [], 0);
            $this->layers->write('blocks', ['probe.tpl@neo' => $entry], 1);
            $this->used = ['Главная'];
            $rights = [...self::EDITOR, ContentEditor::CSS_PERMISSION];

            $restored = $this->state($this->act('restore', ['layer' => 'blocks', 'to' => 1, 'revision' => 2], $rights));
            $discarded = $this->state($this->act('discard', [], $rights));

            foreach ([$restored, $discarded] as $state) {
                self::assertSame('refused', $state['status']);
                self::assertStringContainsString('Главная', $state['reason']);
            }
            self::assertSame(['probe.tpl@neo' => $entry], $this->layers->get('blocks')['draft']);

            $this->used = [];
            self::assertSame(
                'restored',
                $this->state($this->act(
                    'restore',
                    ['layer' => 'blocks', 'to' => 1, 'revision' => 2],
                    $rights,
                ))['status'],
            );
            self::assertSame([], $this->layers->get('blocks')['draft']);
        }

        public function test_discard_resets_only_permitted_layers(): void
        {
            $this->layers->write('texts', ['ru' => ['def.a' => 'А']], 0);
            $this->layers->write('theme', ['delta' => ['a' => 1]], 0);

            $state = $this->state($this->act('discard', [], ['sections.edit']));

            self::assertSame('discarded', $state['status']);
            self::assertSame(['theme'], $this->layers->dirty());
            self::assertSame([], $this->layers->get('texts')['draft']);
        }

        public function test_history_rows_and_rollback(): void
        {
            $this->layers->write('texts', ['ru' => ['def.a' => 'А']], 0);
            $first = $this->publisher->publish(null, []);
            $this->layers->write('texts', ['ru' => ['def.a' => 'Б']], 1);
            $this->publisher->publish(null, []);

            $rows = $this->state($this->act('history', []))['versions'];

            self::assertCount(2, $rows);
            self::assertTrue($rows[0]['current']);
            self::assertFalse($rows[1]['current']);
            self::assertSame('studio.site.history.publish', $rows[1]['title']);
            self::assertSame('studio.site.layers.texts', $rows[1]['layers']);

            $state = $this->state($this->act('rollback', ['id' => $first, 'draft' => '1']));

            self::assertSame('published', $state['status']);
            self::assertSame(['ru' => ['def.a' => 'А']], $this->layers->get('texts')['published']);
            self::assertSame(['ru' => ['def.a' => 'А']], $this->layers->get('texts')['draft']);
            self::assertStringStartsWith(
                'studio.site.history.rollback',
                $this->state($this->act('history', []))['versions'][0]['title'],
            );
        }

        public function test_rollback_leaves_the_layers_the_publisher_may_not_write(): void
        {
            $scripts = \Flute\Core\Modules\Studio\Scripts\SiteScript::LAYER;
            $publisher = ['sections.edit', 'sections.publish'];
            $this->layers->write('texts', ['ru' => ['def.a' => 'А']], 0);
            $this->layers->write($scripts, 'var old = 1;', 0);
            $first = $this->publisher->publish(null, []);
            $this->layers->write('texts', ['ru' => ['def.a' => 'Б']], 1);
            $this->layers->write($scripts, 'var live = 2;', 1);
            $this->publisher->publish(null, []);

            $result = $this->act('rollback', ['id' => $first], $publisher);

            self::assertSame('published', $this->state($result)['status']);
            self::assertSame(['ru' => ['def.a' => 'А']], $this->layers->get('texts')['published']);
            self::assertSame('var live = 2;', $this->layers->get($scripts)['published'], 'the owner\'s layer stays');
            self::assertStringContainsString('studio.site.layers.' . $scripts, json_encode($result->operations()));

            $recorded = ( new \Flute\Core\Modules\Studio\Revisions\VersionStore(( new \ReflectionProperty(
                $this->publisher,
                'db',
            ) )->getValue($this->publisher)) )->latest(true);
            self::assertSame('var live = 2;', $recorded['layers'][$scripts], 'the version says what is live');

            // Only the owner's layer differs now: nothing this publisher may bring back.
            self::assertSame('forbidden', $this->state($this->act('rollback', ['id' => $first], $publisher))['status']);

            $this->act('rollback', ['id' => $first], [...$publisher, 'admin.boss']);
            self::assertSame('var old = 1;', $this->layers->get($scripts)['published']);
        }

        public function test_rollback_takes_only_what_was_live_once(): void
        {
            $scripts = \Flute\Core\Modules\Studio\Scripts\SiteScript::LAYER;
            $this->layers->write('texts', ['ru' => ['def.a' => 'А']], 0);
            $this->publisher->publish(null, []);
            $this->layers->write($scripts, 'var draft = 1;', 0);
            $db = ( new \ReflectionProperty($this->publisher, 'db') )->getValue($this->publisher);
            $checkpoint = ( new \Flute\Core\Modules\Studio\Revisions\VersionStore($db) )->record(
                \Flute\Core\Database\Entities\SiteVersion::CHECKPOINT,
                ['layers' => array_map(static fn(array $row): mixed => $row['draft'], $this->layers->all())],
                [],
                'mine',
            );

            $state = $this->state($this->act('rollback', ['id' => $checkpoint], [...self::EDITOR, 'admin.boss']));

            self::assertSame('invalid', $state['status']);
            self::assertNull($this->layers->get($scripts)['published'], 'a draft snapshot never goes live this way');
            self::assertSame('invalid', $this->state($this->act('rollback', ['id' => 4242]))['status']);

            $this->expectException(\InvalidArgumentException::class);
            $this->publisher->rollback($checkpoint);
        }

        public function test_history_rows_fall_back_when_the_author_is_unknown(): void
        {
            $this->layers->write('texts', ['ru' => ['def.a' => 'А']], 0);
            $this->publisher->publish(null, []);

            $rows = $this->state($this->act('history', []))['versions'];

            self::assertSame('studio.history_meta.unknown_author', $rows[0]['author']);
        }

        private function act(
            string $action,
            array $input,
            array $rights = self::EDITOR,
            ?FrameSchema $frame = null,
        ): ActionResult {
            $ctx = $this->ctx($input, $rights);
            $descriptor = $this->surface($frame)->actions($ctx)->get($action);

            self::assertNotNull($descriptor, $action);
            self::assertTrue($descriptor->isAuthorized($ctx), $action . ' not authorized');

            return $descriptor->run($ctx, static fn(): never => throw new \LogicException());
        }

        private function state(ActionResult $result): array
        {
            foreach ($result->operations() as $operation) {
                if ($operation['event'] === StudioSiteSurface::EVENT_STATE) {
                    return (array) $operation['payload'];
                }
            }

            self::fail('no state event');
        }

        /** @param list<string> $rights */
        private function ctx(array $input, array $rights): PageContext
        {
            return new PageContext($input, [], static fn(array $asked): bool => array_diff($asked, $rights) === []);
        }

        private function surface(?FrameSchema $frame = null): StudioSiteSurface
        {
            $registry = new SectionRegistry();
            $registry->register(TemplateProbeSection::class);
            $translations = $this->createMock(TranslationService::class);
            $usage = new class(fn(): array => $this->used) extends VariantUsage {
                public function __construct(
                    private \Closure $used,
                ) {
                }

                public function pages(string $type, string $variant): array
                {
                    return ( $this->used )();
                }
            };

            return new StudioSiteSurface(
                $this->layers,
                $this->publisher,
                new TextOverrides($this->layers, new SiteView($this->layers), $translations),
                new InsertStore($this->layers, $registry, new DocumentNormalizer($registry), static fn(): bool => true),
                new BlockOverrideStore($this->layers, $registry, $usage),
                new SkeletonStore($this->layers, $frame ?? new FrameSchema(self::createStub(ThemeManager::class))),
                new \Flute\Core\Modules\Studio\Scripts\SiteScript($this->layers),
            );
        }
    }
}
