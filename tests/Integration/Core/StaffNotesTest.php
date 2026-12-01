<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxClaims;
use Flute\Core\Moderation\InboxHistory;
use Flute\Core\Moderation\StaffNotes;
use Flute\Core\Players\Actor;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\FakeInboxSource;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StaffNotesTest extends IntegrationTestCase
{
    private const SOURCE = 'phpunit_notes';

    private const RIGHT = 'notes.moderate';

    /** @var list<object> */
    private array $created = [];

    public function test_notes_exist_only_with_their_right_and_only_on_a_record_the_actor_may_see(): void
    {
        $app = $this->boot();
        $subject = ['item' => self::SOURCE . ':1'];

        $this->become(self::RIGHT);
        $plain = (string) $this->get($app, '/staff?source=' . self::SOURCE . '&item=1')->getContent();
        self::assertStringNotContainsString(
            'data-staff-tab="notes"',
            $plain,
            'the notes tab is drawn without the right',
        );
        self::assertStringContainsString('data-staff-tab="history"', $plain);
        self::assertSame(403, $this->post($app, '/staff/notes', $subject + ['text' => 'SEAM-DENIED'])->getStatusCode());

        $this->become(StaffNotes::PERMISSION);
        self::assertSame(
            403,
            $this->post($app, '/staff/notes', $subject + ['text' => 'SEAM-FOREIGN'])->getStatusCode(),
            'a note was left on a record of a queue the actor does not work',
        );
        self::assertSame([], $app->get(StaffNotes::class)->counts(StaffNotes::ITEM, [self::SOURCE . ':1']));

        $this->become(self::RIGHT, StaffNotes::PERMISSION);
        $added = $this->post($app, '/staff/notes', $subject + ['text' => 'SEAM-NOTE']);
        self::assertSame(200, $added->getStatusCode());
        self::assertStringContainsString('SEAM-NOTE', (string) $added->getContent());
        self::assertStringContainsString(
            'id="staff-notes-count" hx-swap-oob="true"> · 1<',
            (string) $added->getContent(),
        );

        $page = (string) $this->get($app, '/staff?source=' . self::SOURCE . '&item=1')->getContent();
        self::assertStringContainsString('data-staff-tab="notes"', $page);
        self::assertStringContainsString('SEAM-NOTE', $page);
        self::assertMatchesRegularExpression(
            '/data-staff-noted="item:' . self::SOURCE . ':1"(?![^>]*\bhidden\b)[^>]*>/',
            $page,
            'the list does not mark the record that has notes',
        );
        self::assertMatchesRegularExpression('/data-staff-noted="item:' . self::SOURCE . ':2"[^>]*\bhidden\b/', $page);
    }

    public function test_a_note_is_removed_by_its_author_or_by_whoever_oversees_the_team(): void
    {
        $app = $this->boot();
        $notes = $app->get(StaffNotes::class);
        $subject = ['item' => self::SOURCE . ':1'];

        $author = $this->become(self::RIGHT, StaffNotes::PERMISSION);
        $own = $notes->add(StaffNotes::ITEM, self::SOURCE . ':1', $author->id, 'SEAM-OWN');
        $kept = $notes->add(StaffNotes::ITEM, self::SOURCE . ':1', $author->id, 'SEAM-KEPT');

        $this->become(self::RIGHT, StaffNotes::PERMISSION);
        self::assertSame(403, $this->post($app, '/staff/notes/delete', $subject + ['id' => $kept])->getStatusCode());
        self::assertSame([self::SOURCE . ':1' => 2], $notes->counts(StaffNotes::ITEM, [self::SOURCE . ':1']));
        self::assertStringNotContainsString(
            'data-staff-note-delete',
            (string) $this->get($app, '/staff?source=' . self::SOURCE . '&item=1')->getContent(),
            'a colleague is offered to delete a note that is not theirs',
        );

        $this->become(self::RIGHT, StaffNotes::PERMISSION, Inbox::TEAM_PERMISSION);
        self::assertSame(403, $this->post($app, '/staff/notes/delete', [
            'item' => self::SOURCE . ':2',
            'id' => $kept,
        ])->getStatusCode(), 'a note is removed through a request naming another record');
        $lead = $this->post($app, '/staff/notes/delete', $subject + ['id' => $kept]);
        self::assertSame(200, $lead->getStatusCode());
        self::assertStringNotContainsString('SEAM-KEPT', (string) $lead->getContent());

        user()->clearCurrentUser();
        user()->setCurrentUser($author);
        self::assertSame(200, $this->post($app, '/staff/notes/delete', $subject + ['id' => $own])->getStatusCode());
        self::assertSame([], $notes->counts(StaffNotes::ITEM, [self::SOURCE . ':1']));
    }

    public function test_a_note_is_escaped_keeps_its_lines_and_is_refused_when_empty_or_too_long(): void
    {
        $app = $this->boot();
        $this->become(self::RIGHT, StaffNotes::PERMISSION);
        $player = new Player();
        $player->name = 'PHPUnitNoted' . bin2hex(random_bytes(3));
        $player->saveOrFail();
        $this->created[] = $player;
        $subject = ['player' => (string) $player->id];

        $html = (string) $this->post(
            $app,
            '/staff/notes',
            $subject
            + [
                'text' => "SEAM <script>alert(1)</script>\nsecond line",
            ],
        )->getContent();
        self::assertStringContainsString("SEAM &lt;script&gt;alert(1)&lt;/script&gt;\nsecond line", $html);
        self::assertStringNotContainsString('<script>alert(1)', $html);

        $long = (string) $this->post(
            $app,
            '/staff/notes',
            $subject
            + [
                'text' => str_repeat('я', StaffNotes::MAX_LENGTH + 1),
            ],
        )->getContent();
        self::assertStringContainsString(
            str_replace(':max', (string) StaffNotes::MAX_LENGTH, __('staff.notes.error_too_long')),
            $long,
        );
        self::assertStringContainsString(str_repeat('я', 50), $long, 'the refused text was thrown away');

        $empty = (string) $this->post($app, '/staff/notes', $subject + ['text' => " \n "])->getContent();
        self::assertStringContainsString(__('staff.notes.error_empty'), $empty);
        self::assertSame(
            [(string) $player->id => 1],
            $app->get(StaffNotes::class)->counts(StaffNotes::PLAYER, [(string) $player->id]),
        );

        $fits = $this->post($app, '/staff/notes', $subject + ['text' => str_repeat('я', StaffNotes::MAX_LENGTH)]);
        self::assertStringNotContainsString('aria-invalid', (string) $fits->getContent());
    }

    public function test_counts_for_a_list_are_one_read_whatever_its_length(): void
    {
        $app = $this->boot();
        $author = $this->become(self::RIGHT, StaffNotes::PERMISSION);
        $notes = $app->get(StaffNotes::class);
        $keys = array_map(static fn(int $i): string => self::SOURCE . ':' . $i, range(1, 40));
        foreach ([1, 1, 7] as $i) {
            $notes->add(StaffNotes::ITEM, self::SOURCE . ':' . $i, $author->id, 'SEAM-COUNTED');
        }

        $counts = [];
        $queries = $this->queriesOf(static function () use ($notes, $keys, &$counts): void {
            $counts = $notes->counts(StaffNotes::ITEM, $keys);
        });
        self::assertSame([self::SOURCE . ':1' => 2, self::SOURCE . ':7' => 1], $counts);
        self::assertCount(1, $queries, implode(PHP_EOL, $queries));
        self::assertSame([], $this->queriesOf(static fn() => $notes->counts(StaffNotes::ITEM, [])));
    }

    public function test_what_is_done_with_a_record_shows_in_its_history_with_who_did_it(): void
    {
        $app = $this->boot();
        $colleague = $this->become(self::RIGHT);
        $moderator = $this->become(self::RIGHT, StaffNotes::PERMISSION);
        $moderator->name = 'SEAM-MODERATOR';
        $moderator->save();
        $claims = $app->get(InboxClaims::class);

        $claims->take(self::SOURCE, '2', $moderator->id);
        $this->post($app, '/staff/notes', ['item' => self::SOURCE . ':2', 'text' => 'SEAM-NOTE']);
        $claims->take(self::SOURCE, '2', $colleague->id, true);
        $claims->release(self::SOURCE, '2', $colleague->id);
        $app->get(Inbox::class)->run(
            self::SOURCE,
            '2',
            'reports.note',
            Actor::fromUser($moderator),
            FluteRequest::create('/wire', 'POST'),
        );

        $events = $app->get(InboxHistory::class)->of(self::SOURCE, '2');
        self::assertSame(
            [
                [InboxHistory::ACTION, $moderator->id],
                [InboxHistory::RELEASED, $colleague->id],
                [InboxHistory::TAKEN_OVER, $colleague->id],
                [InboxHistory::NOTE, $moderator->id],
                [InboxHistory::TAKEN, $moderator->id],
            ],
            array_map(static fn(array $event): array => [$event['event'], $event['actor']], $events),
        );
        self::assertSame('SEAM-NOTE', $events[0]['label']);
        self::assertSame(
            [],
            $app->get(InboxHistory::class)->of(self::SOURCE, '3'),
            'a record shows the history of another one',
        );

        $page = (string) $this->get($app, '/staff?source=' . self::SOURCE . '&item=2')->getContent();
        $tab = substr($page, (int) strpos($page, 'id="tab__staff-history"'));
        self::assertStringContainsString(str_replace(':action', 'SEAM-NOTE', __('staff.history.action')), $tab);
        self::assertStringContainsString(__('staff.history.taken'), $tab);
        self::assertStringContainsString('SEAM-MODERATOR', $tab);
    }

    protected function tearDown(): void
    {
        try {
            db()
                ->delete('staff_notes')
                ->where('subject_key', 'like', self::SOURCE . ':%')
                ->run();
            db()->delete('audit_logs')->where('entity', 'inbox')->run();
            db()->delete('inbox_claims')->where('source', self::SOURCE)->run();
            foreach ($this->created as $row) {
                if ($row instanceof Player) {
                    db()
                        ->delete('staff_notes')
                        ->where('subject_type', 'player')
                        ->where('subject_key', (string) $row->id)
                        ->run();
                }
            }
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
        $app->get(SurfaceRegistry::class)->add(
            SurfaceKeys::MODERATION_INBOX,
            new FakeInboxSource(self::SOURCE, self::RIGHT),
        );

        return $app;
    }

    private function get(App $app, string $path): Response
    {
        $request = FluteRequest::create($path, 'GET');
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    /** @param array<string, scalar> $input */
    private function post(App $app, string $path, array $input): Response
    {
        $request = FluteRequest::create(
            $path,
            'POST',
            $input
            + [
                '_csrf_token' => $app->get(CsrfTokenService::class)->getToken(),
            ],
        );
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    /** @return list<string> */
    private function queriesOf(callable $run): array
    {
        $log = new class extends AbstractLogger {
            /** @var list<string> */
            public array $queries = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->queries[] = (string) $message;
            }
        };
        $driver = dbal()->database('default')->getDriver();
        self::assertInstanceOf(LoggerAwareInterface::class, $driver);
        $driver->setLogger($log);

        try {
            $run();
        } finally {
            $driver->setLogger(new NullLogger());
        }

        return $log->queries;
    }

    private function become(string ...$permissions): User
    {
        $role = new Role();
        $role->name = 'phpunit_notes_' . bin2hex(random_bytes(3));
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

        $user = new User();
        $user->name = 'PHPUnit Notes Account';
        $user->email = 'phpunit_notes_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->save();
        $this->created[] = $user;
        $user->addRole($role);
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return $user;
    }
}
