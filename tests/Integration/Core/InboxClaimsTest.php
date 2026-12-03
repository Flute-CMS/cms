<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\ClaimTaken;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxClaims;
use Flute\Core\Players\Presence\PresenceLedger;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Wire\WireRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\FakeInboxSource;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class InboxClaimsTest extends IntegrationTestCase
{
    private const SOURCE = 'phpunit_claims';

    private const MINE_HIDDEN = '/data-staff-stat\s+href="[^"]*view=mine"[^>]*\shidden/';
    private const WORKERS = 4;

    /** @var list<object> */
    private array $created = [];

    public function test_a_taken_record_is_marked_hidden_from_colleagues_by_default_and_freed_by_an_action(): void
    {
        $app = $this->boot();
        $source = new FakeInboxSource(self::SOURCE, 'claims.moderate');
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::MODERATION_INBOX, $source);
        $claims = $app->get(InboxClaims::class);

        $plain = $this->become();
        self::assertFalse(
            $this->actions($app, '1')->has(InboxClaims::TAKE),
            'a user without the right can take a record',
        );

        $first = $this->become('claims.moderate');
        $first->name = 'SEAM-HOLDER';
        $first->save();
        $this->act($app, InboxClaims::TAKE, '1');
        self::assertSame($first->id, $claims->active()->holder(self::SOURCE, '1'));

        $own = (string) $this->get($app, '/staff?source=' . self::SOURCE . '&item=1')->getContent();
        self::assertStringContainsString('data-wire-action="' . InboxClaims::RELEASE . '"', $own);
        self::assertDoesNotMatchRegularExpression(self::MINE_HIDDEN, $own, 'the count of own records is not shown');
        self::assertStringContainsString('view=mine', $own);
        self::assertStringContainsString('staff-row__claim', $own);

        $mine = (string) $this->get($app, '/staff?view=mine')->getContent();
        self::assertStringContainsString('SEAM-ITEM-1', $mine);
        self::assertStringContainsString('SEAM-SOURCE-' . self::SOURCE, $mine, 'the row does not name its queue');
        self::assertStringNotContainsString('SEAM-ITEM-2', $mine);
        self::assertStringContainsString('SEAM-ITEM-1', (string) $this->get($app, '/staff/peek')->getContent());

        $second = $this->become('claims.moderate');
        $default = (string) $this->get($app, '/staff?source=' . self::SOURCE)->getContent();
        self::assertStringNotContainsString(
            'SEAM-ITEM-1',
            $default,
            'a record in a colleague\'s work is listed by default',
        );
        self::assertStringContainsString('SEAM-ITEM-2', $default);
        self::assertMatchesRegularExpression(
            self::MINE_HIDDEN,
            $default,
            'the count of own records shows with nothing taken',
        );

        $all = (string) $this->get($app, '/staff?source=' . self::SOURCE . '&claims=all&item=1')->getContent();
        self::assertStringContainsString('SEAM-ITEM-1', $all);
        self::assertStringContainsString('SEAM-HOLDER', $all);
        self::assertStringContainsString('data-wire-action="' . InboxClaims::TAKE_OVER . '"', $all);
        self::assertStringContainsString('data-wire-action="reports.close"', $all, 'a taken record cannot be decided');

        try {
            $claims->take(self::SOURCE, '1', $second->id);
            self::fail('a taken record was taken again');
        } catch (ClaimTaken $taken) {
            self::assertSame($first->id, $taken->holderId);
        }

        $this->act($app, InboxClaims::TAKE_OVER, '1');
        self::assertSame($second->id, $claims->active()->holder(self::SOURCE, '1'));

        $this->act($app, 'reports.close', '1');
        self::assertSame(['1'], $source->closed);
        self::assertNull($claims->active()->holder(self::SOURCE, '1'), 'the action left the claim behind');
        self::assertNotSame(0, $plain->id);
    }

    public function test_a_look_keeps_the_claim_and_a_stale_one_lapses(): void
    {
        $app = $this->boot();
        $app->get(SurfaceRegistry::class)->add(
            SurfaceKeys::MODERATION_INBOX,
            new FakeInboxSource(self::SOURCE, 'claims.moderate'),
        );
        $claims = $app->get(InboxClaims::class);
        $holder = $this->become('claims.moderate');
        $claims->take(self::SOURCE, '2', $holder->id);

        $this->age('2', 5);
        $this->get($app, '/staff?source=' . self::SOURCE . '&item=2');
        self::assertGreaterThan(time() - 60, $this->touched('2'), 'the holder\'s look did not renew the claim');

        $this->age('2', (int) config('moderation.claim_ttl_minutes') + 1);
        self::assertNull($claims->active()->holder(self::SOURCE, '2'), 'a stale claim still counts');
        $other = $this->become('claims.moderate');
        $claims->take(self::SOURCE, '2', $other->id);
        self::assertSame($other->id, $claims->active()->holder(self::SOURCE, '2'));
    }

    public function test_two_moderators_taking_one_record_at_once_leave_one_holder(): void
    {
        $this->boot();
        $users = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $users[] = $this->account()->id;
        }

        $startAt = (string) ( microtime(true) + 1.5 );
        $procs = [];
        $pipes = [];
        foreach ($users as $i => $id) {
            $procs[$i] = proc_open(
                [PHP_BINARY, __DIR__ . '/Fixtures/inbox-claim-race-worker.php', $startAt, self::SOURCE, (string) $id],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$i],
            );
        }
        $out = [];
        foreach ($procs as $i => $proc) {
            $out[$i] = trim((string) stream_get_contents($pipes[$i][1]))
            ?: 'no output: ' . trim((string) stream_get_contents($pipes[$i][2]));
            proc_close($proc);
        }

        $winners = array_values(array_filter($out, static fn(string $line): bool => str_starts_with($line, 'took')));
        self::assertCount(1, $winners, implode(' | ', $out));
        $holder = (int) substr($winners[0], 5);
        self::assertSame(
            array_fill(0, self::WORKERS - 1, 'taken:' . $holder),
            array_values(array_diff($out, $winners)),
            implode(' | ', $out),
        );
        self::assertCount(1, db()->select()->from('inbox_claims')->where('source', self::SOURCE)->fetchAll());
    }

    protected function tearDown(): void
    {
        try {
            db()->delete('inbox_claims')->where('source', self::SOURCE)->run();
            db()->delete('audit_logs')->where('entity', 'inbox')->run();
            user()->clearCurrentUser();
            foreach (array_reverse($this->created) as $row) {
                $row->delete();
            }
        } catch (\Throwable $e) {
            fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
        }

        parent::tearDown();
    }

    private function boot(): App
    {
        $app = $this->bootApp('/staff');
        $app->get(DatabaseConnection::class)->getOrm();

        return $app;
    }

    private function get(App $app, string $path): \Symfony\Component\HttpFoundation\Response
    {
        $request = FluteRequest::create($path, 'GET');
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    private function actions(App $app, string $item): ActionRegistry
    {
        return $app->get(WireRegistry::class)->get(Inbox::ACTIONS_SURFACE)->actions(PageContext::permissive([
            'source' => self::SOURCE,
            'item' => $item,
        ]));
    }

    private function act(App $app, string $action, string $item): void
    {
        $descriptor = $this->actions($app, $item)->get($action);
        self::assertNotNull($descriptor, $action . ' is not offered');
        $app->bind(FluteRequest::class, FluteRequest::create('/wire', 'POST'));
        $descriptor->run(
            PageContext::permissive(['source' => self::SOURCE, 'item' => $item]),
            static fn(string $class) => $app->get($class),
        );
    }

    private function age(string $item, int $minutes): void
    {
        db()
            ->update('inbox_claims', ['touched_at' => new DateTimeImmutable('-' . $minutes . ' minutes')])
            ->where('source', self::SOURCE)
            ->where('item_id', $item)
            ->run();
    }

    private function touched(string $item): int
    {
        $row = db()
            ->select('touched_at')
            ->from('inbox_claims')
            ->where('source', self::SOURCE)
            ->where('item_id', $item)
            ->run()
            ->fetch();

        return PresenceLedger::ts($row['touched_at'] ?? '');
    }

    private function account(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Claims Account';
        $user->email = 'phpunit_claims_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->save();
        $this->created[] = $user;

        return $user;
    }

    private function become(string ...$permissions): User
    {
        $role = new Role();
        $role->name = 'phpunit_claims_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $this->created[] = $role;
        foreach ($permissions as $name) {
            $permission = Permission::query()->where(['name' => $name])->fetchOne();
            if (!$permission instanceof Permission) {
                $permission = new Permission();
                $permission->name = $name;
                $permission->desc = $name;
                $permission->save();
                $this->created[] = $permission;
            }
            $role->addPermission($permission);
        }
        $role->save();

        $user = $this->account();
        $user->addRole($role);
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return $user;
    }
}
