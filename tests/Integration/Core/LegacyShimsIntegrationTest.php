<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Dashboard\Services\DashboardService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Scheduler\Legacy\LegacyScheduler;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use stdClass;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LegacyShimsIntegrationTest extends IntegrationTestCase
{
    private string $tag = '';

    protected function tearDown(): void
    {
        if ($this->tag !== '') {
            db()
                ->delete('payment_gateways')
                ->where('adapter', 'like', 'LegacyShim' . $this->tag . '%')
                ->run();
            cache()->delete('flute.payment_gateways');
        }

        parent::tearDown();
    }

    public function test_legacy_dashboard_tab_call_is_accepted(): void
    {
        $this->bootApp();

        app(DashboardService::class)->addTab(new stdClass(), ['x']);

        $this->addToAssertionCount(1);
    }

    public function test_all_gateways_lists_only_enabled(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->tag = bin2hex(random_bytes(4));
        $on = $this->gateway(enabled: true);
        $off = $this->gateway(enabled: false);
        cache()->delete('flute.payment_gateways');

        $ids = array_map(static fn(PaymentGateway $g): int => $g->id, payments()->getAllGateways());

        self::assertContains($on->id, $ids);
        self::assertNotContains($off->id, $ids);
        self::assertTrue(array_is_list(payments()->getAllGateways()));
    }

    public function test_container_resolves_legacy_scheduler_by_old_name(): void
    {
        $this->bootApp();

        self::assertSame(app(LegacyScheduler::class), app('GO\Scheduler'));
        self::assertSame(app(LegacyScheduler::class), scheduler());
        self::assertInstanceOf('GO\Scheduler', scheduler());
    }

    public function test_a_legacy_job_lands_on_the_task_scheduler(): void
    {
        $this->bootApp();

        scheduler()->call(static fn() => null, [], 'shim-probe')->daily('03:15');

        self::assertSame('15 3 * * *', app(TaskScheduler::class)->get('legacy.shim-probe')?->expression());
    }

    private function gateway(bool $enabled): PaymentGateway
    {
        $gateway = new PaymentGateway();
        $gateway->name = 'Legacy shim ' . $this->tag . ( $enabled ? ' on' : ' off' );
        $gateway->adapter = 'LegacyShim' . $this->tag . ( $enabled ? 'On' : 'Off' );
        $gateway->enabled = $enabled;
        $gateway->fee = 0.0;
        $gateway->bonus = 0.0;
        $gateway->setSettings([]);
        $gateway->saveOrFail();

        return $gateway;
    }
}
