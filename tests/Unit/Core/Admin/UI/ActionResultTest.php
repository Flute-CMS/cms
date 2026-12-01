<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;

final class ActionResultTest extends FluteTestCase
{
    public function test_collects_operations_in_order(): void
    {
        $result = ActionResult::make()
            ->toast('Saved', 'success')
            ->closeSurface('user.edit')
            ->reload('users.table')
            ->markClean('user.edit.form', 'hash123')
            ->event('admin:user-updated', ['id' => 7]);

        $ops = $result->operations();

        self::assertCount(5, $ops);
        self::assertSame('flute:toast', $ops[0]['event']);
        self::assertSame(['message' => 'Saved', 'type' => 'success'], $ops[0]['payload']);
        self::assertSame('flute:surface.close', $ops[1]['event']);
        self::assertSame('flute:form.clean', $ops[3]['event']);
        self::assertSame(['id' => 'user.edit.form', 'snapshot' => 'hash123'], $ops[3]['payload']);
        self::assertSame('admin:user-updated', $ops[4]['event']);
        self::assertTrue($result->isOk());
    }

    public function test_validation_errors_mark_result_failed(): void
    {
        $result = ActionResult::make()->validationErrors(['email' => 'Required']);

        self::assertFalse($result->isOk());
        self::assertSame('flute:form.errors', $result->operations()[0]['event']);
    }

    public function test_dedicated_audit_flag(): void
    {
        $result = ActionResult::make()->toast('ok')->withDedicatedAudit();

        self::assertTrue($result->hasDedicatedAudit());
    }

    public function test_redirect_and_location_are_sanitized(): void
    {
        $result = ActionResult::make()->redirect('/admin/login')->location('/admin/users');

        self::assertSame('/admin/login', $result->getRedirect());
        self::assertSame('/admin/users', $result->getLocation());
    }

    public function test_redirect_rejects_dangerous_url(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ActionResult::make()->redirect('javascript:alert(1)');
    }

    public function test_markclean_without_snapshot_omits_key(): void
    {
        $result = ActionResult::make()->markClean('form.a');
        self::assertSame(['id' => 'form.a'], $result->operations()[0]['payload']);
    }

    public function test_an_error_toast_is_a_refusal_and_any_other_toast_is_not(): void
    {
        self::assertTrue(ActionResult::make()->toast('Saved')->toast('Heads up', 'warning')->isOk());
        self::assertFalse(ActionResult::make()->toast('Not found', 'error')->isOk());
        self::assertFalse(ActionResult::make()->toastWithAction('Failed', 'Retry', '/admin', 'error')->isOk());
        self::assertFalse(ActionResult::make()->toastWithActions('Failed', [], 'error')->isOk());
    }

    public function test_a_success_closes_the_window_it_came_from_and_refreshes_the_page_behind(): void
    {
        $events = static fn(ActionResult $r): array => array_column($r->operations(), 'event');

        $done = ActionResult::make()->toast('Done')->finishing('example.window', '/admin/players/1');
        self::assertSame(['flute:toast', 'flute:surface.close'], $events($done));
        self::assertSame('/admin/players/1', $done->getLocation());

        $elsewhere = ActionResult::make()->location('/admin/shop')->finishing('example.window', '/admin/players/1');
        self::assertSame('/admin/shop', $elsewhere->getLocation());

        $refused = ActionResult::make()->toast('No', 'error')->finishing('example.window', '/admin/players/1');
        self::assertSame(['flute:toast'], $events($refused));
        self::assertNull($refused->getLocation());

        $next = ActionResult::make()->openSurface('example.next')->finishing('example.window', '/admin/players/1');
        self::assertSame(['flute:surface.open'], $events($next));
        self::assertNull($next->getLocation());
    }
}
