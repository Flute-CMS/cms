<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Inserts\ViewMarkingEngine;
use Flute\Core\Modules\Studio\Site\DraftSite;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Modules\Studio\Texts\TranslationKeyRecorder;
use Flute\Core\Modules\Studio\Themes\ThemeSwitch;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A resident worker keeps the container between requests. What a Studio service remembered while it answered
 * an editor (the draft, "record translations", "mark views") must not answer the visitor who comes next.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WorkerRequestMemoTest extends IntegrationTestCase
{
    public function test_a_visitor_after_an_editor_gets_the_published_site(): void
    {
        $this->bootApp('/');
        $view = app(SiteView::class);

        // What the editor's canvas request left behind (an editor cannot be signed in under the CLI).
        $view->current();
        self::set($view, 'current', new DraftSite(app(SiteLayers::class)));
        self::assertTrue($view->isDraft(), 'the same request keeps its answer');

        $this->nextRequest('/');

        self::assertInstanceOf(PublishedSite::class, $view->current());
        self::assertFalse($view->isDraft());
    }

    public function test_what_the_editors_request_switched_on_is_off_for_the_next_one(): void
    {
        $this->bootApp('/');
        $recorder = app(TranslationKeyRecorder::class);
        $frame = app(FrameEditor::class);
        $themes = app(ThemeSwitch::class);

        $recorder->isActive();
        self::set($recorder, 'active', true);
        $recorder->record('def.zz_worker', 'Editor only');
        $frame->get('zz');
        self::set($frame, 'values', ['zz' => 'draft']);
        $frame->brand();
        self::set($frame, 'brand', ['logo' => ['dark' => 'd', 'light' => 'l'], 'name' => 'Draft', 'showName' => true]);
        $themes->active();
        self::set($themes, 'switched', 'zz-draft-theme');
        $engine = new ViewMarkingEngine(
            template()->getBlade()->__call('getEngineResolver', [])->resolve('blade')->getCompiler(),
            app(\Flute\Core\Modules\Studio\Inserts\ViewTrail::class),
            static fn(): bool => false,
        );
        $path = tempnam(sys_get_temp_dir(), 'flute-view') . '.blade.php';
        file_put_contents($path, '<p>hi</p>');

        try {
            $engine->get($path);
            self::set($engine, 'enabled', true);
            $engine->get($path);
            self::assertTrue(
                ( new \ReflectionProperty($engine, 'enabled') )->getValue($engine),
                'kept for the request',
            );

            $this->nextRequest('/');

            self::assertFalse($recorder->isActive());
            self::assertSame(['texts' => [], 'patterns' => []], $recorder->payload());
            self::assertNull($frame->get('zz'));
            self::assertNotSame('Draft', $frame->brand()['name']);
            self::assertNotSame('zz-draft-theme', $themes->active());
            $engine->get($path);
            self::assertFalse(( new \ReflectionProperty($engine, 'enabled') )->getValue($engine), 'asked again');
        } finally {
            @unlink($path);
        }
    }

    public function test_the_views_one_response_rendered_do_not_reach_the_next(): void
    {
        $this->bootApp('/');
        $trail = app(\Flute\Core\Modules\Studio\Inserts\ViewTrail::class);
        $trail->record('zz::worker-only', '/compiled/zz-worker.php');
        self::assertContains('zz::worker-only', $trail->names());

        $this->nextRequest('/');

        self::assertNotContains('zz::worker-only', $trail->names());
        self::assertSame('', $trail->nameOf('/compiled/zz-worker.php'));
    }

    /** What RequestScope does to the request between two requests of a worker. */
    private function nextRequest(string $uri): void
    {
        $_SERVER['REQUEST_URI'] = $uri;
        app()->getContainer()->set(FluteRequest::class, FluteRequest::createFromGlobals());
    }

    private static function set(object $object, string $property, mixed $value): void
    {
        ( new \ReflectionProperty($object, $property) )->setValue($object, $value);
    }
}
