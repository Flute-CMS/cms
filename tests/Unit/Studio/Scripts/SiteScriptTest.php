<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Scripts {
    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(string $path = ''): string
        {
            return '/' . $path;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\e')) {
        function e(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES);
        }
    }
}

namespace Flute\Tests\Unit\Studio\Scripts {
    use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
    use Flute\Core\Modules\Sections\Document\StaleRevisionException;
    use Flute\Core\Modules\Sections\Sections\SectionRegistry;
    use Flute\Core\Modules\Studio\Http\StudioInjector;
    use Flute\Core\Modules\Studio\Inserts\InsertStore;
    use Flute\Core\Modules\Studio\Revisions\FrozenSite;
    use Flute\Core\Modules\Studio\Revisions\SiteVersions;
    use Flute\Core\Modules\Studio\Revisions\VersionStore;
    use Flute\Core\Modules\Studio\Scripts\SiteScript;
    use Flute\Core\Modules\Studio\Site\DraftSite;
    use Flute\Core\Modules\Studio\Site\LayerJournal;
    use Flute\Core\Modules\Studio\Site\PublishedSite;
    use Flute\Core\Modules\Studio\Site\SiteLayers;
    use Flute\Core\Modules\Studio\Site\SitePublisher;
    use Flute\Core\Modules\Studio\Site\SiteView;
    use Flute\Core\Modules\Studio\Skin\SkinCompiler;
    use Flute\Core\Modules\Studio\Texts\TextOverrides;
    use Flute\Core\Modules\Translation\Services\TranslationService;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Studio\Site\SiteDatabase;

    final class SiteScriptTest extends FluteTestCase
    {
        private const ONE = "flute.site.ready(function () { document.body.dataset.one = '1'; });";

        private const TWO = "flute.site.ready(function () { document.body.dataset.two = '2'; });";

        private \Cycle\Database\DatabaseInterface $db;

        private SiteLayers $layers;

        private SiteScript $script;

        private string $assets = '';

        private string|false $shared = false;

        protected function setUp(): void
        {
            parent::setUp();
            // A directory of this run's own: the file counts below must not see a parallel suite's scripts.
            $this->shared = getenv('STUDIO_ASSETS_DIRECTORY');
            $this->assets = 'storage/app/cache-test/studio-assets-' . getmypid() . '-' . bin2hex(random_bytes(3));
            putenv('STUDIO_ASSETS_DIRECTORY=' . $this->assets);
            $this->db = SiteDatabase::make();
            $this->layers = new SiteLayers($this->db, new LayerJournal(false));
            $this->script = new SiteScript($this->layers);
        }

        protected function tearDown(): void
        {
            array_map(unlink(...), glob(SkinCompiler::root() . '/*') ?: []);
            @rmdir(SkinCompiler::root());
            putenv('STUDIO_ASSETS_DIRECTORY' . ( $this->shared === false ? '' : '=' . $this->shared ));

            parent::tearDown();
        }

        public function test_save_reset_and_stale_revision(): void
        {
            self::assertSame('', $this->script->draft());
            self::assertSame(['before' => 0, 'after' => 1], $this->script->save('  ' . self::ONE . "\n"));
            self::assertSame(self::ONE, $this->script->draft());
            self::assertSame([SiteScript::LAYER], $this->layers->dirty());

            try {
                $this->script->save(self::TWO, 0);
                self::fail('a stale revision must be refused');
            } catch (StaleRevisionException) {
                self::assertSame(self::ONE, $this->script->draft());
            }

            self::assertSame(['before' => 1, 'after' => 2], $this->script->reset(1));
            self::assertSame('', $this->script->draft());
        }

        public function test_a_refused_script_saves_nothing(): void
        {
            $this->script->save(self::ONE);

            try {
                $this->script->save("a();\nfunction x() {");
                self::fail('an unclosed brace must be refused');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('(line 2)', $e->getMessage());
            }

            self::assertSame(self::ONE, $this->script->draft());
            self::assertSame(1, $this->script->revision());
        }

        public function test_journal_undo_goes_through_the_lint(): void
        {
            $this->script->save(self::ONE);
            $this->script->save(self::TWO);

            self::assertSame(self::ONE, $this->layers->recall(SiteScript::LAYER, 1));
            self::assertSame(3, $this->script->restore((string) $this->layers->recall(SiteScript::LAYER, 1), 2));
            self::assertSame(self::ONE, $this->script->draft());

            $this->expectException(\InvalidArgumentException::class);
            $this->script->restore('document.write(1)', 3);
        }

        public function test_publish_version_restore_and_public_emit(): void
        {
            $publisher = new SitePublisher($this->db, $this->layers, null, null);
            $view = new SiteView($this->layers);
            $guest = fn(): string => StudioInjector::siteScript(new PublishedSite($this->layers, false));

            $this->script->save(self::ONE);

            // A draft: the canvas gets it, a visitor does not — whatever ?studio= the visitor sends.
            self::assertSame('', $guest());
            self::assertInstanceOf(PublishedSite::class, $view->for(false, 'canvas'));
            $draft = $this->tag(new DraftSite($this->layers));
            self::assertStringContainsString(self::ONE, $this->body($draft));

            $publisher->publish();
            $published = $publisher->history()[0]['id'];
            self::assertSame($draft, $this->tag(new PublishedSite($this->layers, false)));

            $this->script->save(self::TWO);
            self::assertStringContainsString(self::ONE, $this->body($guest()));
            self::assertStringContainsString(self::TWO, $this->body($this->tag(new DraftSite($this->layers))));
            self::assertSame(1, $publisher->pending()['layers'][SiteScript::LAYER]);

            // A frozen view (version preview, share link) runs no script at all.
            self::assertSame('', StudioInjector::siteScript(new FrozenSite($this->layers->drafts(), [], true)));

            $registry = new SectionRegistry();
            $versions = new SiteVersions(
                $this->db,
                $this->layers,
                new VersionStore($this->db),
                new TextOverrides($this->layers, $view, $this->createMock(TranslationService::class)),
                new InsertStore($this->layers, $registry, new DocumentNormalizer($registry), static fn(): bool => true),
            );

            self::assertSame([], $versions->restore($published, static fn(): bool => false, true)['layers']);
            self::assertSame(
                [SiteScript::LAYER],
                $versions->restore($published, static fn(): bool => true, true)['layers'],
            );
            self::assertSame(self::ONE, $this->script->draft());
        }

        public function test_the_draft_script_runs_for_the_owner_only(): void
        {
            $publisher = new SitePublisher($this->db, $this->layers, null, null);
            $draft = new DraftSite($this->layers);

            $this->script->save(self::ONE);
            self::assertSame('', $this->tag($draft, owner: false), 'nothing is live yet: an editor runs nothing');
            self::assertStringContainsString(self::ONE, $this->body($this->tag($draft)));

            $publisher->publish();
            $this->script->save(self::TWO);
            $draft = new DraftSite($this->layers);
            $editor = $this->tag($draft, owner: false);

            self::assertSame(
                $this->tag(new PublishedSite($this->layers, false)),
                $editor,
                'the live script, as a visitor',
            );
            self::assertStringNotContainsString(self::TWO, $this->body($editor));
            self::assertStringContainsString(self::TWO, $this->body($this->tag($draft)));
        }

        public function test_a_draft_file_is_gone_once_its_text_is_no_longer_the_draft(): void
        {
            $publisher = new SitePublisher($this->db, $this->layers, null, null);
            $file = fn(string $script): string => $this->path(SiteScript::tag($script));

            $this->script->save(self::ONE);
            $one = $file(self::ONE);
            self::assertFileExists($one);

            $this->script->save(self::TWO);
            self::assertFileDoesNotExist($one, 'an overwritten draft leaves no readable copy');
            $two = $file(self::TWO);

            $publisher->publish();
            self::assertFileExists($two, 'the live file stays');

            $last = $two;

            // Many draft saves never push the live file out.
            for ($i = 0; $i < 25; $i++) {
                $this->script->save('var n = ' . $i . ';');
                $last = $file('var n = ' . $i . ';');
            }

            self::assertFileExists($two);
            self::assertFileExists($last);
            self::assertCount(2, glob(dirname($two) . '/' . SiteScript::PREFIX . '*.js'));

            $publisher->discard([SiteScript::LAYER]);
            self::assertFileDoesNotExist($last, 'a discarded draft too');

            $this->script->save(self::ONE);
            $one = $file(self::ONE);
            $publisher->publish();
            self::assertFileDoesNotExist($two, 'what was live before the publish');
            self::assertFileExists($one);

            $this->script->reset();
            $publisher->publish();
            self::assertSame([], glob(dirname($two) . '/' . SiteScript::PREFIX . '*.js'));
        }

        public function test_tag_wraps_the_script_and_counts_the_lines_before_it(): void
        {
            self::assertSame('', SiteScript::tag(''));
            self::assertSame('', SiteScript::tag("  \n"));
            self::assertSame('', SiteScript::tag(str_repeat('a', SiteScript::MAX + 1)));

            $tag = SiteScript::tag(self::ONE);
            $body = $this->body($tag);
            $lines = explode("\n", $body);

            self::assertMatchesRegularExpression(
                '#^<script defer src="[^"]*/site-[a-f0-9]{16}\.js" data-studio-site-script data-line="(\d+)" nonce="[^"]+"></script>$#',
                $tag,
            );
            preg_match('/data-line="(\d+)"/', $tag, $m);
            self::assertSame(self::ONE, $lines[(int) $m[1]], 'author line 1 = file line data-line + 1');
            self::assertStringContainsString('flute.site = {', $body);
            self::assertStringEndsWith("}catch(e){window.flute.site.fail(e)}\n", $body);
            self::assertSame($tag, SiteScript::tag(self::ONE), 'content-addressed');
        }

        private function tag(DraftSite|PublishedSite $site, bool $owner = true): string
        {
            return StudioInjector::siteScript($site, $owner);
        }

        private function body(string $tag): string
        {
            return (string) file_get_contents($this->path($tag));
        }

        private function path(string $tag): string
        {
            self::assertSame(1, preg_match('#/(site-[a-f0-9]{16}\.js)"#', $tag, $m), $tag);

            return SkinCompiler::root() . '/' . $m[1];
        }
    }
}
