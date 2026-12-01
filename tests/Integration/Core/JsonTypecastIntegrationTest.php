<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserActionLog;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Round-trips arrays through a migrated entity (UserActionLog) against real MySQL. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class JsonTypecastIntegrationTest extends IntegrationTestCase
{
    public function test_json_column_round_trips_through_the_typecast_as_an_array(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $action = 'phpunit.json.' . bin2hex(random_bytes(6));
        $email = 'phpunit_json_' . bin2hex(random_bytes(6)) . '@example.test';
        $payload = [
            'string' => 'значение',
            'int' => 7,
            'bool' => true,
            'nested' => ['a' => 1, 'list' => ['x', 'y']],
        ];

        try {
            // The owner cascade cannot resolve a null user, so seed a throwaway user to own the rows.
            $user = new User();
            $user->name = 'PHPUnit JSON';
            $user->email = $email;
            $user->verified = true;
            $user->approved = true;
            $user->balance = 0.0;
            $user->save();

            $log = new UserActionLog();
            $log->action = $action;
            $log->user = $user;
            $log->setData($payload);
            $log->save();

            self::assertSame($payload, $log->getData());

            $reloaded = UserActionLog::query()->where('action', $action)->fetchOne();
            self::assertInstanceOf(UserActionLog::class, $reloaded);

            self::assertIsArray($reloaded->data);
            self::assertSame($payload, $reloaded->getData());

            $empty = new UserActionLog();
            $empty->action = $action . '.empty';
            $empty->user = $user;
            $empty->setData([]);
            $empty->save();

            $reloadedEmpty = UserActionLog::query()
                ->where('action', $action . '.empty')
                ->fetchOne();
            self::assertInstanceOf(UserActionLog::class, $reloadedEmpty);
            self::assertNull($reloadedEmpty->data);
            self::assertNull($reloadedEmpty->getData());
        } finally {
            foreach (UserActionLog::query()->where('action', 'like', 'phpunit.json.%')->fetchAll() as $row) {
                if ($row instanceof UserActionLog) {
                    $row->delete();
                }
            }

            $seeded = User::query()->where('email', $email)->fetchOne();
            if ($seeded instanceof User) {
                $seeded->delete();
            }
        }
    }
}
