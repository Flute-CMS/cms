<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Wire\StudioSiteSurface;
use Flute\Core\Router\Middlewares\RequestIdMiddleware;
use Flute\Core\Wire\WireEngine;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Admin mutations leave an audit row naming what changed and the request it came in. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminAuditRowsIntegrationTest extends IntegrationTestCase
{
    private int $since = 0;

    private string $requestId = '';

    public function test_a_mutating_admin_action_is_recorded_with_its_input_redacted(): void
    {
        $this->boot();

        try {
            $recorder = new AdminAuditRecorder();
            $recorder->recordAction('saveSettings', PageContext::permissive([
                'title' => 'Site',
                'password' => 'hunter2',
            ]));
            $recorder->recordAction('status', PageContext::permissive(['title' => 'poll']));

            $rows = $this->rows();
            self::assertSame(['admin.action.saveSettings'], array_keys($rows), 'a read-only action leaves no row');
            self::assertSame('admin', $rows['admin.action.saveSettings']->entity);
            self::assertSame(
                ['request_id' => $this->requestId, 'input' => ['title' => 'Site', 'password' => '[redacted]']],
                $rows['admin.action.saveSettings']->getPayload(),
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_an_action_that_recorded_itself_gets_no_generic_row_beside(): void
    {
        $this->boot();

        try {
            $registry = (new ActionRegistry())
                ->register(ActionDescriptor::make('saveExample')->handler(static function (): ActionResult {
                    ( new AdminAuditRecorder() )->record('example.thing.saved', 'example_thing', '7');

                    return ActionResult::make()->toast('saved');
                }))
                ->register(ActionDescriptor::make('saveOther')->handler(
                    static fn(): ActionResult => ActionResult::make()->toast('saved'),
                ));

            AdminUI::executor()->execute($registry, 'saveExample', PageContext::permissive([]));
            self::assertSame(['example.thing.saved'], array_keys($this->rows()));

            AdminUI::executor()->execute($registry, 'saveOther', PageContext::permissive([]));
            self::assertSame(['example.thing.saved', 'admin.action.saveOther'], array_keys($this->rows()));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_lookup_and_a_visitors_own_step_leave_no_generic_row(): void
    {
        $this->boot();

        try {
            $saved = static fn(): ActionResult => ActionResult::make()->toast('saved');
            $registry = (new ActionRegistry())
                ->register(ActionDescriptor::make('lintExample')->readOnly()->handler($saved))
                ->register(ActionDescriptor::make('saveCart')->handler($saved))
                ->register(ActionDescriptor::make('saveGated')->authorize('admin.example')->handler($saved));

            $ctx = PageContext::permissive([]);
            $wire = WireEngine::executor();

            AdminUI::executor()->execute($registry, 'lintExample', $ctx);
            $wire->execute($registry, 'saveCart', $ctx);
            self::assertSame([], array_keys($this->rows()));

            $wire->execute($registry, 'saveGated', $ctx);
            self::assertSame(['admin.action.saveGated'], array_keys($this->rows()));

            WireEngine::executor(staff: true)->execute($registry, 'saveCart', $ctx);
            self::assertSame(['admin.action.saveGated', 'admin.action.saveCart'], array_keys($this->rows()));
        } finally {
            $this->cleanup();
        }
    }

    public function test_studio_names_what_it_discarded_instead_of_a_screen_operation(): void
    {
        $this->boot();
        $kept = db()->select()->from(SiteLayers::TABLE)->fetchAll();

        try {
            $surface = app(StudioSiteSurface::class);
            $ctx = static fn(array $input): PageContext => PageContext::permissive($input);
            $wire = WireEngine::executor(staff: true);
            $revision = app(SiteLayers::class)->get('css')['revision'];

            $wire->execute($surface->actions($ctx([])), 'status', $ctx([]));
            $wire->execute($surface->actions($ctx([])), 'css', $ctx([
                'css' => 'a{color:red}',
                'revision' => $revision,
            ]));
            $wire->execute($surface->actions($ctx([])), 'discard', $ctx([]));

            $rows = $this->rows();
            self::assertSame(['admin.action.css', 'studio.discard'], array_keys($rows));
            self::assertSame('studio_draft', $rows['studio.discard']->entity);
            self::assertContains('css', $rows['studio.discard']->getPayload()['layers'] ?? []);
        } finally {
            db()->delete(SiteLayers::TABLE)->run();
            foreach ($kept as $row) {
                db()->insert(SiteLayers::TABLE)->values($row)->run();
            }
            $this->cleanup();
        }
    }

    public function test_content_mutations_are_recorded_with_what_they_touched(): void
    {
        $this->boot();

        try {
            $content = new ContentAuditRecorder();
            $content->logCleared('phpunit.log');
            $content->redirectsCacheCleared();
            $content->broadcastSent(['target' => 'all']);
            $content->currencyRatesUpdated(['updated' => 3]);
            $content->navigationReordered([1, 2]);
            $content->footerReordered([4, 5]);

            $rows = $this->rows();
            $payloads = array_map(static fn(AuditLog $row): ?array => $row->getPayload(), $rows);
            $rid = ['request_id' => $this->requestId];

            self::assertSame('phpunit.log', $rows['admin.log.cleared']->entityId);
            self::assertSame($rid + ['file' => 'phpunit.log'], $payloads['admin.log.cleared']);
            self::assertSame($rid, $payloads['admin.redirects.cache_cleared']);
            self::assertSame($rid + ['target' => 'all'], $payloads['admin.notification.broadcast_sent']);
            self::assertSame($rid + ['updated' => 3], $payloads['admin.currency.rates_updated']);
            self::assertSame($rid + ['ids' => [1, 2]], $payloads['admin.navigation.reordered']);
            self::assertSame($rid + ['ids' => [4, 5]], $payloads['admin.footer.reordered']);
            self::assertSame('footer_item', $rows['admin.footer.reordered']->entity);
        } finally {
            $this->cleanup();
        }
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->since = (int) db()->select()->from('audit_logs')->max('id');
        $this->requestId = 'phpunit-' . bin2hex(random_bytes(6));
        request()->attributes->set(RequestIdMiddleware::ATTRIBUTE, $this->requestId);
    }

    /** @return array<string, AuditLog> by action */
    private function rows(): array
    {
        $rows = [];
        foreach (AuditLog::query()->where('id', '>', $this->since)->orderBy('id')->fetchAll() as $row) {
            $rows[$row->action] = $row;
        }

        return $rows;
    }

    private function cleanup(): void
    {
        db()->delete('audit_logs')->where('id', '>', $this->since)->run();
    }
}
