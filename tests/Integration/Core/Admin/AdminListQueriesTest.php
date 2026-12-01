<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use DateTimeImmutable;
use Flute\Admin\Packages\NotificationTemplates\Controllers\AdminNotificationsController;
use Flute\Admin\Packages\Payment\Queries\ChargebackListQuery;
use Flute\Admin\Packages\Server\Queries\ServerListQuery;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\DatabaseTimingLogger;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Notifications\Services\NotificationService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerAwareInterface;
use Stringable;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminListQueriesTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return [
            'notifications',
            'servers',
            'panel_connections',
            'payment_chargebacks',
            'payment_reversals',
            'payment_invoices',
        ];
    }

    public function test_server_panel_queries_do_not_grow_with_the_number_of_panels(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $prefix = 'phpunit' . bin2hex(random_bytes(6));
        $panels = [];
        for ($i = 0; $i < 8; $i++) {
            $id = $this->insert('panel_connections', [
                'name' => $prefix . '-panel-' . $i,
                'url' => 'https://example.test',
                'last_status' => $i === 0 ? 'error' : 'ok',
            ]);
            $panels[] = $id;
            $this->insertServer($prefix . '-server-' . $i, $id);
        }
        $this->insertServer($prefix . '-server-shared', $panels[0]);
        $this->insertServer($prefix . '-server-unset', null);
        $this->insertServer($prefix . '-server-missing', PHP_INT_MAX >> 32);

        $query = new ServerListQuery();
        $readPanels = static function (string $search) use ($query): array {
            DatabaseTimingLogger::reset();
            $result = $query->all(TableState::fromQuery(['q' => $search]));
            $reads = array_filter(
                array_column(DatabaseTimingLogger::getQueries(), 'query'),
                static fn(string $sql): bool => preg_match('/FROM `?\w*panel_connections`?\b/i', $sql) === 1,
            );
            self::assertCount(1, $reads);

            return $result;
        };
        self::assertCount(1, $readPanels($prefix . '-server-0'));
        $result = $readPanels($prefix . '-server-');
        self::assertCount(11, $result);
        $rows = array_column($result, null, 'name');
        self::assertSame($prefix . '-panel-0', $rows[$prefix . '-server-shared']['panel_name']);
        self::assertSame('fail', $rows[$prefix . '-server-0']['health']['panel']);
        self::assertSame('ok', $rows[$prefix . '-server-1']['health']['panel']);
        self::assertFalse($rows[$prefix . '-server-unset']['panel']);
        self::assertFalse($rows[$prefix . '-server-missing']['panel']);
    }

    public function test_the_small_notification_read_leaves_the_full_feed_available(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $user = $this->makeUser();
        $other = $this->makeUser();
        user()->setCurrentUser($user, announce: false);
        $newer = new DateTimeImmutable('2026-01-02 00:00:00');
        $older = new DateTimeImmutable('2026-01-01 00:00:00');
        $ids = [];
        for ($i = 0; $i < 105; $i++) {
            $ids[] = $this->insertNotification($user, $i === 0 ? $newer : $older);
        }
        $this->insertNotification($other, $newer);

        template()->addNamespace('admin-ui', path('app/Core/Modules/Admin/UI/Resources/views'));
        cache()->set('admin_alerts_scan', time(), 600);
        $reads = new class extends AbstractLogger {
            /** @var list<array{sql: string, rows: mixed}> */
            public array $lists = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $sql = (string) $message;
                if (preg_match('/\bFROM `?\w*notifications`?\s.*\bORDER BY\b/is', $sql) === 1) {
                    $this->lists[] = ['sql' => $sql, 'rows' => $context['rowCount'] ?? null];
                }
            }
        };
        $driver = db()->getDriver();
        self::assertInstanceOf(LoggerAwareInterface::class, $driver);
        $driver->setLogger($reads);
        app(AdminNotificationsController::class)->feed(FluteRequest::create('/admin/notifications/feed'));
        self::assertCount(1, $reads->lists);
        self::assertMatchesRegularExpression('/\bLIMIT (?:\?|20\b)/i', $reads->lists[0]['sql']);
        self::assertSame(20, $reads->lists[0]['rows']);

        $service = new NotificationService();
        $small = $service->all(limit: 20);
        self::assertSame([$ids[0], ...array_slice(array_reverse($ids), 0, 19)], array_column($small, 'id'));
        self::assertCount(100, $service->all());
        $cached = $this->questions(static fn(): array => $service->all(limit: 20));
        self::assertSame(0, $cached['count']);
        self::assertSame(array_column($small, 'id'), array_column($cached['result'], 'id'));
        self::assertSame($ids[104], $service->page(false, 1)['items'][0]->id);
        self::assertSame(105, $service->countUnread());
    }

    public function test_chargebacks_keep_the_blocked_filter_and_page_rows(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $user = $this->makeUser();
        $prefix = 'phpunit' . bin2hex(random_bytes(6));
        $query = new ChargebackListQuery();
        $ids = [];
        foreach ([false, true, false] as $day => $resolved) {
            $createdAt = new DateTimeImmutable('2026-01-0' . ( $day + 1 ));
            $invoice = $this->insert('payment_invoices', [
                'user_id' => $user->id,
                'gateway' => 'test',
                'transaction_id' => $prefix . $day,
                'amount' => 10,
                'original_amount' => 10,
                'is_paid' => true,
            ]);
            $ids[] = $invoice;
            $this->insert('payment_chargebacks', [
                'user_id' => $user->id,
                'invoice_id' => $invoice,
                'amount' => 10,
                'resolved_at' => $resolved ? $createdAt : null,
            ]);
            $this->insert('payment_reversals', [
                'invoice_id' => $invoice,
                'event_id' => $prefix . $day,
                'type' => 'dispute_lost',
                'created_at' => $createdAt,
            ]);
        }
        DatabaseTimingLogger::reset();
        $page = $query->paginate(TableState::fromQuery(['q' => $prefix, 'page' => 2, 'per_page' => 1]));
        self::assertMatchesRegularExpression('/FROM `?\w*payment_chargebacks`?.*WHERE .*`?invoice_id`? (?:IN|=)/i', implode("\n", array_column(
            DatabaseTimingLogger::getQueries(),
            'query',
        )));
        self::assertSame(3, $page['total']);
        self::assertSame([$ids[1]], array_column($page['rows'], 'id'));
        self::assertFalse($page['rows'][0]['blocked']);

        $first = $query->paginate(TableState::fromQuery(['q' => $prefix, 'per_page' => 1]));
        self::assertSame([$ids[2]], array_column($first['rows'], 'id'));
        self::assertTrue($first['rows'][0]['blocked']);

        $blocked = $query->paginate(TableState::fromQuery([
            'q' => $prefix,
            'page' => 2,
            'per_page' => 1,
            'filters' => ['status' => 'blocked'],
        ], filterKeys: ['status']));
        self::assertSame(2, $blocked['total']);
        self::assertSame([$ids[0]], array_column($blocked['rows'], 'id'));
        self::assertTrue($blocked['rows'][0]['blocked']);
        self::assertSame(
            ['rows' => [], 'total' => 3],
            $query->paginate(TableState::fromQuery(['q' => $prefix, 'page' => 4, 'per_page' => 1])),
        );
    }

    private function insertServer(string $name, ?int $panelId): void
    {
        $this->insert('servers', [
            'name' => $name,
            'ip' => '127.0.0.1',
            'port' => 27015,
            'mod' => '730',
            'enabled' => false,
            'panel_connection_id' => $panelId,
        ]);
    }

    private function insertNotification(User $user, DateTimeImmutable $createdAt): int
    {
        return $this->insert('notifications', [
            'user_id' => $user->id,
            'type' => 'text',
            'title' => 'Test',
            'content' => 'Example',
            'created_at' => $createdAt,
        ]);
    }

    private function makeUser(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Admin List';
        $user->email = 'phpunit_admin_list_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        return $user;
    }

    /** @param array<string, mixed> $values */
    private function insert(string $table, array $values): int
    {
        $values += ['created_at' => new DateTimeImmutable()];

        return (int) db()->insert($table)->values($values)->run();
    }

    /** @return array{count: int, result: array} */
    private function questions(callable $work): array
    {
        $before = (int) db()->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];
        $result = $work();
        $after = (int) db()->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];

        return ['count' => $after - $before - 1, 'result' => $result];
    }
}
