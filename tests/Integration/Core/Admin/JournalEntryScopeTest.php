<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Logs\Surfaces\JournalEntrySurface;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class JournalEntryScopeTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return ['audit_logs', 'users'];
    }

    public function test_without_view_all_only_ones_own_entry_opens(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        $author = $this->user('author');
        $viewer = $this->user('viewer');

        $log = new AuditLog();
        $log->actor = $author;
        $log->action = 'admin.action.save';
        $log->entity = 'settings';
        $log->save();

        $own = new AuditLog();
        $own->actor = $viewer;
        $own->action = 'admin.action.save';
        $own->entity = 'settings';
        $own->save();

        user()->setCurrentUser($viewer);
        $surface = new JournalEntrySurface();

        self::assertNull($surface->resolveRecord(PageContext::permissive(['id' => 'audit:' . $log->id])));
        self::assertInstanceOf(
            AuditLog::class,
            $surface->resolveRecord(PageContext::permissive([
                'id' => 'audit:' . $own->id,
            ])),
        );
    }

    private function user(string $tag): User
    {
        $user = new User();
        $user->name = 'PHPUnit journal ' . $tag;
        $user->email = 'phpunit_journal_' . $tag . '_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        return $user;
    }
}
