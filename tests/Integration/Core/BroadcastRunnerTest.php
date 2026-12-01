<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastRecipientResolver;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastRunner;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\NotificationBroadcast;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BroadcastRunnerTest extends IntegrationTestCase
{
    /** @var list<int> */
    private array $users = [];

    protected function tearDown(): void
    {
        if ($this->users !== []) {
            $db = db();
            foreach (['notifications' => 'user_id', 'payment_invoices' => 'user_id'] as $table => $column) {
                $db->delete($table, [$column => ['IN' => new Parameter($this->users)]])->run();
            }
            $db->delete('player_identities', ['external_ref' => ['IN' => new Parameter(array_map(
                'strval',
                $this->users,
            ))]])->run();
            $db->delete('players', ['name' => ['IN' => new Parameter(array_map(
                static fn(int $id): string => 'p' . $id,
                $this->users,
            ))]])->run();
            $db->delete('player_sessions', ['server_id' => ['IN' => new Parameter([990001, 990002])]])->run();
            $db->delete('notification_broadcasts', ['title' => ['LIKE' => 'PHPUnit broadcast%']])->run();
            $db->delete('users', ['id' => ['IN' => new Parameter($this->users)]])->run();
        }
        parent::tearDown();
    }

    public function test_period_audiences_pick_the_right_people(): void
    {
        $this->boot();
        $online = $this->user(lastLogged: '-2 minutes');
        $week = $this->user(lastLogged: '-5 days');
        $old = $this->user(lastLogged: '-60 days');
        $this->invoice($week, '-3 days');
        $this->invoice($old, '-40 days');
        $this->session($online, 990001, '-1 day');
        $this->session($week, 990002, '-2 days');
        $this->session($old, 990001, '-50 days');

        $ids = fn(array $audience): array => array_values(array_intersect(
            $this->resolve($audience),
            [$online, $week, $old],
        ));

        self::assertSame([$online], $ids(['target' => 'online']));
        self::assertSame([$online, $week], $ids(['target' => 'active', 'days' => 7]));
        self::assertSame([$online, $week, $old], $ids(['target' => 'active', 'days' => 90]));
        self::assertSame([$week], $ids(['target' => 'buyers', 'days' => 30]));
        self::assertSame([$week, $old], $ids(['target' => 'buyers', 'days' => 60]));
        self::assertSame([$online, $week], $ids(['target' => 'players', 'days' => 30]));
        self::assertSame([$online], $ids(['target' => 'players', 'days' => 30, 'server' => 990001]));
        self::assertSame([$online, $old], $ids(['target' => 'players', 'days' => 90, 'server' => 990001]));
    }

    public function test_a_rate_limited_broadcast_goes_out_in_steps_with_personal_text_and_stops_on_cancel(): void
    {
        $this->boot();
        $people = [$this->user(), $this->user(), $this->user(), $this->user(), $this->user()];
        $runner = new BroadcastRunner();
        $broadcast = $runner->create($this->draft($people, rate: 2), null);

        self::assertSame(5, $broadcast->total);
        self::assertSame(2, $runner->step($broadcast->id));
        self::assertSame(2, $runner->step($broadcast->id));
        self::assertSame([1, 1, 1, 1, 0], array_map($this->bellCount(...), $people));

        $note = db()->select('title', 'content')->from('notifications')->where('user_id', $people[0])->fetchAll()[0];
        self::assertSame('PHPUnit broadcast for Tester\\_' . $people[0], $note['content']);
        self::assertSame('Hi Tester_' . $people[0], $note['title']);

        self::assertTrue($runner->cancel($broadcast->id));
        self::assertSame(0, $runner->step($broadcast->id));
        self::assertSame(0, $this->bellCount($people[4]));
        self::assertFalse($runner->cancel($broadcast->id));

        $row = $this->row($broadcast->id);
        self::assertSame([NotificationBroadcast::CANCELLED, 4, 4], [
            $row['status'],
            (int) $row['processed'],
            (int) $row['reached'],
        ]);
    }

    public function test_a_scheduled_broadcast_waits_for_its_time_and_then_finishes_in_one_tick(): void
    {
        $this->boot();
        $people = [$this->user(), $this->user(), $this->user()];
        $runner = new BroadcastRunner();
        $broadcast = $runner->create($this->draft($people), null, new DateTimeImmutable('+1 hour'));

        $runner->tick();
        self::assertSame(NotificationBroadcast::SCHEDULED, $this->row($broadcast->id)['status']);
        self::assertSame(0, $this->bellCount($people[0]));

        $runner->tick(new DateTimeImmutable('+61 minutes'));
        $row = $this->row($broadcast->id);
        self::assertSame([NotificationBroadcast::DONE, 3], [$row['status'], (int) $row['reached']]);
        self::assertSame([1, 1, 1], array_map($this->bellCount(...), $people));

        $runner->tick(new DateTimeImmutable('+62 minutes'));
        self::assertSame([1, 1, 1], array_map($this->bellCount(...), $people));
    }

    private function boot(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();
    }

    /**
     * @param list<int> $people
     * @return array<string, mixed>
     */
    private function draft(array $people, int $rate = 0): array
    {
        return [
            'target' => 'users',
            'users' => $people,
            'channels' => ['inapp'],
            'title' => 'Hi {name}',
            'content' => 'PHPUnit broadcast for {name}',
            'rate' => $rate,
        ];
    }

    /**
     * @param array<string, mixed> $audience
     * @return list<int>
     */
    private function resolve(array $audience): array
    {
        $ids = [];
        foreach (( new BroadcastRecipientResolver() )->batches($audience) as $batch) {
            $ids = [...$ids, ...$batch];
        }

        return $ids;
    }

    private function user(?string $lastLogged = null): int
    {
        $user = new User();
        $user->name = 'Tester_pending';
        $user->email = 'phpunit_br_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->name = 'Tester_' . $user->id;
        $user->save();
        $this->users[] = $user->id;
        if ($lastLogged !== null) {
            db()->update('users', ['last_logged' => new DateTimeImmutable($lastLogged)], ['id' => $user->id])->run();
        }

        return $user->id;
    }

    private function invoice(int $user, string $paidAt): void
    {
        db()
            ->insert('payment_invoices')
            ->values([
                'user_id' => $user,
                'gateway' => 'phpunit',
                'transaction_id' => 'phpunit-' . bin2hex(random_bytes(4)),
                'amount' => 10,
                'original_amount' => 10,
                'is_paid' => true,
                'status' => 'paid',
                'paid_at' => new DateTimeImmutable($paidAt),
                'created_at' => new DateTimeImmutable($paidAt),
            ])
            ->run();
    }

    private function session(int $user, int $server, string $seenAt): void
    {
        $db = db();
        $player = (int) $db
            ->insert('players')
            ->values(['name' => 'p' . $user, 'created_at' => new DateTimeImmutable()])
            ->run();
        $db
            ->insert('player_identities')
            ->values([
                'player_id' => $player,
                'type' => 'user',
                'external_ref' => (string) $user,
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
        $db
            ->insert('player_sessions')
            ->values([
                'player_id' => $player,
                'server_id' => $server,
                'identity_type' => 'user',
                'identity_value' => (string) $user,
                'started_at' => new DateTimeImmutable($seenAt),
                'last_seen_at' => new DateTimeImmutable($seenAt),
                'seconds' => 60,
                'source' => 'sync',
            ])
            ->run();
    }

    private function bellCount(int $user): int
    {
        return db()->select()->from('notifications')->where('user_id', $user)->count();
    }

    /** @return array<string, mixed> */
    private function row(int $id): array
    {
        return db()->select()->from('notification_broadcasts')->where('id', $id)->fetchAll()[0];
    }
}
