<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Wire\StudioCommentsSurface;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A write restriction closes writing canvas comments in its scope and nothing else. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StudioCommentsRestrictionTest extends IntegrationTestCase
{
    use ModerationHarness;

    private const MARK = 'SEAM-STUDIO-COMMENT-';

    public function test_a_restricted_editor_neither_opens_nor_answers_a_thread_but_still_reads_and_resolves(): void
    {
        $app = $this->boot();
        $restrictions = $app->get(WriteRestrictions::class);
        $editor = $this->account(1, EditTarget::PERMISSION);
        $this->actAs($editor);
        $surface = $app->get(StudioCommentsSurface::class);
        $act = static function (string $action, array $input = []) use ($surface): ActionResult {
            $context = PageContext::permissive($input + ['page' => '/', 'block' => 'b1']);

            return $surface->actions($context)->get($action)->run($context, static fn(string $class) => app($class));
        };

        $restrictions->restrict($editor, CommentWriter::SCOPE, null, 'elsewhere');
        $act('open', ['text' => self::MARK . 'free']);
        $thread = $this->stored('free');
        self::assertNotNull($thread, 'a restriction in another scope closed canvas comments');

        foreach ([StudioCommentsSurface::WRITE_SCOPE, '*'] as $scope) {
            $row = $restrictions->restrict($editor, $scope, null, 'SEAM-REASON-' . $scope);
            foreach (['open' => [], 'reply' => ['thread' => $thread]] as $action => $input) {
                $said = self::said($act($action, $input + ['text' => self::MARK . 'closed']));
                self::assertStringContainsString('SEAM-REASON-' . $scope, $said, $action . ' in ' . $scope);
                self::assertNull($this->stored('closed'), $action . ' was written in ' . $scope);
            }
            self::assertStringNotContainsString('SEAM-REASON', self::said($act('list')));
            self::assertStringNotContainsString('SEAM-REASON', self::said($act('resolve', ['thread' => $thread])));
            $restrictions->lift($row);
        }

        $act('reply', ['thread' => $thread, 'text' => self::MARK . 'closed']);
        self::assertNotNull($this->stored('closed'), 'a lifted restriction still closes canvas comments');
    }

    public function test_an_editor_past_the_first_hundred_can_still_be_mentioned(): void
    {
        $app = $this->boot();
        $author = $this->account(1, EditTarget::PERMISSION);

        for ($i = 0; $i < 100; $i++) {
            $user = new User();
            $user->name = 'PHPUnit Mod ' . bin2hex(random_bytes(3));
            $user->email = 'phpunit_mod_' . bin2hex(random_bytes(4)) . '@example.test';
            $user->verified = true;
            $user->save();
            $this->created[] = $user;
            $user->addRole($author->roles[0]);
            $user->save();
        }

        $late = $this->account(1, EditTarget::PERMISSION);
        $this->actAs($author);
        $surface = $app->get(StudioCommentsSurface::class);
        $context = PageContext::permissive([
            'page' => '/',
            'block' => 'b1',
            'text' => self::MARK . 'mention',
            'mentions' => [$late->id],
        ]);
        $surface->actions($context)->get('open')->run($context, static fn(string $class) => app($class));

        $row = db()
            ->select('mentions')
            ->from('studio_comments')
            ->where('body', self::MARK . 'mention')
            ->fetchAll()[0] ?? [];
        self::assertSame([$late->id], json_decode((string) ( $row['mentions'] ?? '' ), true));
    }

    protected function tearDown(): void
    {
        try {
            db()
                ->delete('studio_comments')
                ->where('body', 'like', self::MARK . '%')
                ->run();
            foreach ($this->created as $made) {
                if ($made instanceof User) {
                    db()->delete('user_write_restrictions')->where('user_id', $made->id)->run();
                    db()->delete('notifications')->where('user_id', $made->id)->run();
                }
            }
            $this->dropCreated();
        } catch (\Throwable $e) {
            fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
        }

        parent::tearDown();
    }

    private function stored(string $mark): ?int
    {
        $row =
            db()
                ->select('id')
                ->from('studio_comments')
                ->where('body', self::MARK . $mark)
                ->fetchAll()[0] ?? null;

        return $row === null ? null : (int) $row['id'];
    }

    private static function said(ActionResult $result): string
    {
        return (string) json_encode($result->operations(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function boot(): App
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();

        return $app;
    }
}
