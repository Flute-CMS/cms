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
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Modules\Studio\Scripts\SiteScript;
    use Flute\Core\Modules\Studio\Site\LayerJournal;
    use Flute\Core\Modules\Studio\Site\SiteLayers;
    use Flute\Core\Modules\Studio\Wire\StudioScriptsSurface;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Studio\Site\SiteDatabase;

    final class StudioScriptsSurfaceTest extends FluteTestCase
    {
        private const EDITOR = ['sections.edit', 'sections.theme', 'sections.css', 'sections.publish', 'admin.ai'];

        private SiteLayers $layers;

        private StudioScriptsSurface $surface;

        protected function setUp(): void
        {
            parent::setUp();
            $this->layers = new SiteLayers(SiteDatabase::make(), new LayerJournal(false));
            $this->surface = new StudioScriptsSurface(new SiteScript($this->layers));
        }

        public function test_a_plain_editor_gets_nothing(): void
        {
            $this->layers->write(SiteScript::LAYER, 'var secret = 1;', 0);
            $ctx = $this->ctx(['script' => 'var a;', 'revision' => 1], self::EDITOR);

            self::assertFalse($this->surface->authorize($ctx));
            self::assertNull($this->surface->renderFragment(StudioScriptsSurface::FRAGMENT_SHEET, $ctx));

            foreach (['read', 'lint', 'save', 'reset'] as $action) {
                $descriptor = $this->surface->actions($ctx)->get($action);

                self::assertNotNull($descriptor);
                self::assertFalse($descriptor->isAuthorized($ctx), $action);
                // Even run past the descriptor's own check, the handler refuses.
                $events = $this->events($descriptor->run($ctx, static fn(): never => throw new \LogicException()));
                self::assertSame(['flute:toast'], array_keys($events), $action);
            }

            self::assertSame('var secret = 1;', $this->layers->get(SiteScript::LAYER)['draft']);
        }

        public function test_owner_reads_lints_saves_and_resets(): void
        {
            $sheet = json_decode((string) $this->surface->renderFragment('sheet', $this->ctx([])), true);
            self::assertSame(['script' => '', 'revision' => 0, 'max' => SiteScript::MAX], $sheet);

            $lint = $this->call('lint', ['script' => "a();\nb(("])[StudioScriptsSurface::EVENT_LINT]['diagnostics'];
            self::assertSame([2, 'unclosed', 'error'], [$lint[0]['line'], $lint[0]['code'], $lint[0]['severity']]);
            self::assertSame(
                [],
                $this->call('lint', ['script' => 'a();'])[StudioScriptsSurface::EVENT_LINT]['diagnostics'],
            );

            $state = $this->call('save', ['script' => 'a();', 'revision' => 0])[StudioScriptsSurface::EVENT_STATE];
            self::assertSame(['saved', 1, 4, 0], [
                $state['status'],
                $state['revision'],
                $state['bytes'],
                $state['before'],
            ]);

            $state = $this->call('save', ['script' => 'b();', 'revision' => 0])[StudioScriptsSurface::EVENT_STATE];
            self::assertSame('stale', $state['status']);

            $state = $this->call('save', [
                'script' => 'document.write(1)',
                'revision' => 1,
            ])[StudioScriptsSurface::EVENT_STATE];
            self::assertSame('invalid', $state['status']);
            self::assertSame('forbidden', $state['diagnostics'][0]['code']);
            self::assertSame('a();', $this->layers->get(SiteScript::LAYER)['draft']);

            $state = $this->call('reset', ['revision' => 1])[StudioScriptsSurface::EVENT_STATE];
            self::assertSame(['saved', 2, 0], [$state['status'], $state['revision'], $state['bytes']]);
            self::assertSame('ok', $this->call('read', [])[StudioScriptsSurface::EVENT_STATE]['status']);
        }

        /** @return array<string, array> */
        private function call(string $action, array $input): array
        {
            $ctx = $this->ctx($input);
            $descriptor = $this->surface->actions($ctx)->get($action);

            self::assertNotNull($descriptor);
            self::assertTrue($descriptor->isAuthorized($ctx));

            return $this->events($descriptor->run($ctx, static fn(): never => throw new \LogicException()));
        }

        /** @return array<string, array> */
        private function events(\Flute\Admin\UI\Action\ActionResult $result): array
        {
            $out = [];

            foreach ($result->operations() as $operation) {
                if (isset($operation['event'])) {
                    $out[(string) $operation['event']] = (array) $operation['payload'];
                }
            }

            return $out;
        }

        /** @param list<string> $rights */
        private function ctx(array $input, array $rights = ['admin.boss']): PageContext
        {
            return new PageContext($input, [], static fn(array $asked): bool => array_diff($asked, $rights) === []);
        }
    }
}
