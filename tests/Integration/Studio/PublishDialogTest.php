<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Revisions\RevisionsWiring;
use Flute\Core\Modules\Studio\Site\DraftSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Wire\StudioCheckSurface;
use Flute\Core\Modules\Studio\Wire\StudioSiteSurface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** What the publish dialog reads: the pending rows, the warnings of a listed layer, and the draft head it previews with. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PublishDialogTest extends IntegrationTestCase
{
    private const RIGHTS = ['sections.edit', 'sections.css', 'sections.theme', 'sections.publish', 'admin.boss'];

    public function test_a_pending_site_template_brings_its_own_warnings_under_its_layer_key(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        // The web half of the provider's boot (skipped in CLI) is where the checks are registered.
        RevisionsWiring::boot($app->getContainer());
        $layers = $app->get(SiteLayers::class);
        $store = $app->get(SkeletonStore::class);
        $before = $layers->get(SkeletonStore::LAYER);

        try {
            $store->save('<aside id="sidebar-nav"></aside>{{&main}}{{&footer}}', '');

            $rows = $this->event($app->get(StudioSiteSurface::class), 'pending', [])['rows'];
            self::assertContains(SkeletonStore::LAYER, array_column($rows, 'layer'), 'the dialog lists the layer');

            $issues = $this->event($app->get(StudioCheckSurface::class), 'state', [
                'checks' => array_values(array_filter(array_column($rows, 'layer'))),
            ])['issues'];

            self::assertNotSame([], $issues);
            self::assertSame([SkeletonStore::LAYER], array_values(array_unique(array_column($issues, 'check'))));
            self::assertSame(['warning'], array_values(array_unique(array_column($issues, 'severity'))));
            self::assertContains(__('studio.checks.skeleton.no_navigation'), array_column($issues, 'message'));

            self::assertSame([], $this->event($app->get(StudioCheckSurface::class), 'state', ['checks' => [
                'scripts',
            ]])['issues'], 'a layer without a check of its name has nothing to say');
        } finally {
            $layers->write(SkeletonStore::LAYER, $before['draft'], $layers->get(SkeletonStore::LAYER)['revision']);
        }
    }

    public function test_the_scripts_layer_is_a_row_of_its_own(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $layers = $app->get(SiteLayers::class);
        $before = $layers->get('scripts');

        try {
            $layers->write(
                'scripts',
                'var publishDialogTest = ' . random_int(1, PHP_INT_MAX) . ';',
                $before['revision'],
            );
            $row =
                array_values(array_filter(
                    $this->event($app->get(StudioSiteSurface::class), 'pending', [])['rows'],
                    static fn(array $row): bool => $row['layer'] === 'scripts',
                ))[0] ?? null;

            self::assertNotNull($row);
            self::assertSame(__('studio.site.layers.scripts'), $row['label']);
            self::assertSame(__('studio-editor.scripts.node'), $row['label'], 'named like its node in Structure');
            self::assertNotContains(
                'scripts',
                array_column(
                    $this->event(
                        $app->get(StudioSiteSurface::class),
                        'pending',
                        [],
                        [
                            'sections.edit',
                            'sections.css',
                            'sections.theme',
                            'sections.publish',
                        ],
                    )['rows'],
                    'layer',
                ),
                'the owner only',
            );
        } finally {
            $layers->write('scripts', $before['draft'], $layers->get('scripts')['revision']);
        }
    }

    public function test_the_draft_skin_tag_is_the_same_on_every_response(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $site = new DraftSite($app->get(SiteLayers::class));
        $state = $app->get(SkinEditor::class)->state();

        $head = StudioInjector::skinHead($site, $state);

        // The theme's head merge dedupes by the element's markup: anything per-response adds one tag per merge.
        self::assertStringStartsWith('<style data-studio-draft>', $head);
        self::assertSame($head, StudioInjector::skinHead($site, $state));
    }

    /**
     * @param list<string> $rights
     * @return array<string, mixed>
     */
    private function event(object $surface, string $action, array $input, array $rights = self::RIGHTS): array
    {
        $ctx = new PageContext($input, [], static fn(array $asked): bool => array_diff($asked, $rights) === []);
        $descriptor = $surface->actions($ctx)->get($action);

        self::assertNotNull($descriptor, $action);

        foreach ($descriptor->run(
            $ctx,
            static fn(): never => throw new \LogicException(),
        )->operations() as $operation) {
            if (str_ends_with((string) $operation['event'], '.state')) {
                return (array) $operation['payload'];
            }
        }

        self::fail('no state event from ' . $action);
    }
}
