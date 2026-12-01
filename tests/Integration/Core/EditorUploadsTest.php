<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Markdown\EditorController;
use Flute\Core\Markdown\EditorUploads;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Storage\PublicFiles;
use Flute\Core\Storage\StorageManager;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use Flute\Tests\Support\Storage\MemoryDisk;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EditorUploadsTest extends IntegrationTestCase
{
    use ModerationHarness;

    /** @var list<string> */
    private array $stored = [];

    protected function tearDown(): void
    {
        foreach ($this->stored as $path) {
            @unlink(BASE_PATH . 'public/' . ltrim((string) parse_url($path, PHP_URL_PATH), '/'));
        }
        try {
            db()
                ->delete('editor_uploads')
                ->where(
                    'scope',
                    'IN',
                    new \Cycle\Database\Injection\Parameter(['example', 'unclaimed', EditorUploads::DISCUSSION]),
                )
                ->run();
            $this->dropCreated();
        } catch (\Throwable $e) {
            fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
        }
        parent::tearDown();
    }

    public function test_a_real_picture_is_stored_and_anything_else_is_refused(): void
    {
        $app = $this->bootApp();
        $uploads = $app->get(EditorUploads::class);
        $user = $this->account(0);

        $url = $uploads->store($user, $this->file($this->png(), 'shot.png'), EditorUploads::DISCUSSION);
        $this->stored[] = $url;
        self::assertMatchesRegularExpression('#^assets/uploads/[0-9a-f]{32}\.(png|webp)$#', $url);

        // A script named like a picture: the type is read from the content.
        $this->refused(fn() => $uploads->store(
            $user,
            $this->file("<?php echo 1; ?>\n<script>alert(1)</script>", 'evil.png'),
            EditorUploads::DISCUSSION,
        ));
        // An SVG is never taken: it can carry script.
        $this->refused(fn() => $uploads->store(
            $user,
            $this->file('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'x.svg'),
            EditorUploads::DISCUSSION,
        ));
    }

    public function test_the_size_the_switch_and_a_site_wide_restriction_refuse(): void
    {
        $app = $this->bootApp();
        $app->setLang('en');
        $uploads = $app->get(EditorUploads::class);
        $user = $this->account(0);

        config()->set('discussion.editor.upload_max_mb', 1);
        $this->refused(fn() => $uploads->store(
            $user,
            $this->file($this->png() . str_repeat("\0", 1_100_000), 'big.png'),
            EditorUploads::DISCUSSION,
        ), 'MB');

        config()->set('discussion.editor.uploads', false);
        $this->refused(fn() => $uploads->store($user, $this->file($this->png(), 'off.png'), EditorUploads::DISCUSSION));
        config()->set('discussion.editor.uploads', true);

        $app->get(WriteRestrictions::class)->restrict($user, '*', new DateTimeImmutable('+1 hour'), 'spam');
        $this->refused(fn() => $uploads->store(
            $user,
            $this->file($this->png(), 'restricted.png'),
            EditorUploads::DISCUSSION,
        ));
    }

    public function test_a_scope_policy_narrows_the_site_switch_and_the_request_carries_a_signed_scope(): void
    {
        $app = $this->bootApp();
        $user = $this->account(0);
        EditorUploads::policy('example', static fn($who, string $context): bool => $context === 'open');

        self::assertTrue(EditorUploads::allows($user, 'example', 'open'));
        self::assertFalse(EditorUploads::allows($user, 'example', 'shut'));
        self::assertTrue(EditorUploads::allows($user, 'nobody-registered', 'x'));
        config()->set('discussion.editor.uploads', false);
        self::assertFalse(EditorUploads::allows($user, 'example', 'open'));
        config()->set('discussion.editor.uploads', true);
        $this->refused(fn() => $app->get(EditorUploads::class)->store(
            $user,
            $this->file($this->png(), 'shut.png'),
            'example',
            'shut',
        ));

        // The editor renders a signed address; a request that swaps the context is refused before any store.
        $this->actAs($user);
        $html = (string) view('ui::components.markdown-editor', ['scope' => 'example', 'context' => 'open'])->render();
        self::assertStringContainsString(
            'sig=' . EditorUploads::signature($user, 'example', 'open'),
            html_entity_decode($html),
        );
        self::assertStringNotContainsString(
            'data-editor-upload-url',
            (string) view('ui::components.markdown-editor', ['scope' => 'example', 'context' => 'shut'])->render(),
        );
        $forged = FluteRequest::create(
            '/editor/upload?scope=example&context=other&sig=' . EditorUploads::signature($user, 'example', 'open'),
            'POST',
        );
        self::assertSame(
            403,
            $app->get(EditorController::class)->upload($forged, $app->get(EditorUploads::class))->getStatusCode(),
        );

        // No scope, no picture: neither a request without one, nor an editor that names none, nor a direct store.
        $bare = FluteRequest::create('/editor/upload', 'POST');
        self::assertSame(
            403,
            $app->get(EditorController::class)->upload($bare, $app->get(EditorUploads::class))->getStatusCode(),
        );
        self::assertFalse(EditorUploads::allows($user, ''));
        self::assertStringNotContainsString(
            'data-editor-upload-url',
            (string) view('ui::components.markdown-editor', [])->render(),
        );
        self::assertStringContainsString(
            'data-editor-upload-url',
            (string) view('ui::components.markdown-editor', ['scope' => EditorUploads::DISCUSSION])->render(),
        );
        $this->refused(fn() => $app->get(EditorUploads::class)->store(
            $user,
            $this->file($this->png(), 'bare.png'),
            '',
        ));
    }

    public function test_mention_hints_list_accounts_by_login_or_shown_name_for_a_signed_in_writer(): void
    {
        $app = $this->bootApp();
        $writer = $this->account(0);
        $prefix = 'hint' . bin2hex(random_bytes(3));
        foreach (['a', 'b'] as $suffix) {
            $user = $this->account(0);
            $user->login = $prefix . $suffix;
            $user->saveOrFail();
        }
        $this->actAs($writer);
        $request = FluteRequest::create('/editor/mentions', 'GET', ['q' => $prefix]);
        $app->bind(FluteRequest::class, $request);

        $rows = json_decode((string) $app->get(EditorController::class)->mentions($request)->getContent(), true);

        self::assertSame([$prefix . 'a', $prefix . 'b'], array_column($rows, 'login'));
        $shown = $this->account(0);
        $shown->login = 'other' . $prefix;
        $shown->name = 'Морковка' . $prefix;
        $shown->saveOrFail();
        $byName = FluteRequest::create('/editor/mentions', 'GET', ['q' => 'Морковка' . $prefix]);
        self::assertSame(
            ['other' . $prefix],
            array_column(
                json_decode((string) $app->get(EditorController::class)->mentions($byName)->getContent(), true),
                'login',
            ),
        );
        $odd = FluteRequest::create('/editor/mentions', 'GET', ['q' => "a' OR 1=1"]);
        self::assertSame(
            [],
            json_decode((string) $app->get(EditorController::class)->mentions($odd)->getContent(), true),
        );
    }

    public function test_a_text_names_its_pictures_by_path_and_shows_them_from_the_current_disk(): void
    {
        $app = $this->bootApp();
        config()->set('app.url', 'https://site.test');
        $name = bin2hex(random_bytes(16)) . '.webp';
        $old = new MemoryDisk('https://old-bucket.test');
        $app->bind(PublicFiles::class, new PublicFiles(new StorageManager(['default' => 'memory'], BASE_PATH, null, [
            'memory' => $old,
        ]), BASE_PATH . 'public/'));
        $written = (string) PublicFiles::address('assets/uploads/' . $name);
        self::assertSame('https://old-bucket.test/assets/uploads/' . $name, $written);

        $app->bind(PublicFiles::class, new PublicFiles(new StorageManager(['default' => 'memory'], BASE_PATH, null, [
            'memory' => new MemoryDisk(),
        ]), BASE_PATH . 'public/'));
        $text =
            "![a](assets/uploads/{$name})\n\n![b](https://site.test/assets/uploads/{$name})\n\n"
            . "![c](https://elsewhere.test/assets/uploads/{$name})";

        $html = markdown()->parse($text, true, true, false);
        self::assertSame(2, substr_count($html, 'src="https://bucket.test/assets/uploads/' . $name . '"'));
        self::assertStringContainsString('href="https://elsewhere.test/assets/uploads/' . $name . '"', $html);

        $app->bind(PublicFiles::class, new PublicFiles(new StorageManager(['default' => 'memory'], BASE_PATH, null, [
            'memory' => $old,
        ]), BASE_PATH . 'public/'));
        $html = markdown()->parse("![a]({$written})", true, true, false);
        self::assertStringContainsString('<img src="https://old-bucket.test/assets/uploads/' . $name . '"', $html);
    }

    public function test_a_picture_no_text_of_its_scope_references_is_deleted_after_the_grace(): void
    {
        $app = $this->bootApp();
        $uploads = $app->get(EditorUploads::class);
        $user = $this->account(0);
        $kept = $this->stored[] = $uploads->store($user, $this->file($this->png(), 'a.png'), 'example');
        $orphan = $this->stored[] = $uploads->store($user, $this->file($this->png(), 'b.png'), 'example');
        $unclaimed = $this->stored[] = $uploads->store($user, $this->file($this->png(), 'c.png'), 'unclaimed');
        $disk = static fn(string $url): string => BASE_PATH
        . 'public/'
        . ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        EditorUploads::references('example', static fn(array $names): array => array_values(array_intersect($names, [basename(
            $kept,
        )])));

        // A killed earlier run may leave rows past the grace; sweep() counts every one of them.
        db()->delete('editor_uploads', ['created_at' => ['<' => new DateTimeImmutable('-25 hours')]])->run();

        self::assertSame(0, $uploads->sweep(), 'a picture inside the grace is kept: its text may still be written');
        db()->update('editor_uploads', ['created_at' => new DateTimeImmutable('-3 days')])->run();
        self::assertSame(1, $uploads->sweep());
        self::assertFileExists($disk($kept));
        self::assertFileDoesNotExist($disk($orphan));
        self::assertFileExists($disk($unclaimed), 'a scope that answers nothing about references keeps its pictures');
        self::assertSame(2, (int) db()->select()->from('editor_uploads')->where('user_id', $user->id)->count());

        self::assertSame(
            [basename($kept)],
            EditorUploads::foundIn('editor_uploads.path')([basename($kept), 'ffffffffffffffffffffffffffffffff.png']),
        );
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function file(string $bytes, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'edtest');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function refused(callable $run, string $contains = ''): void
    {
        try {
            $this->stored[] = (string) $run();
            self::fail('expected a refusal');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString($contains, $e->getMessage());
        }
    }
}
