<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Sticker;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\CommentableRegistry;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Discussion\Exceptions\DiscussionDenied;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Discussion\Stickers\StickerPacks;
use Flute\Core\Discussion\Wire\CommentHtml;
use Flute\Core\Discussion\Wire\ReactionStrip;
use Flute\Tests\Support\Discussion\FakeCommentable;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StickersTest extends IntegrationTestCase
{
    use ModerationHarness;

    private const TYPE = 'phpunit.article';

    /** @var list<StickerPack> */
    private array $packs = [];

    protected static function ownedTables(): array
    {
        return ['sticker_packs', 'stickers', 'comments'];
    }

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                foreach ($this->packs as $pack) {
                    app(StickerPacks::class)->delete($pack);
                }
                db()->delete('reactions')->where('subject_type', 'like', 'phpunit.%')->run();
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_a_pack_limited_to_roles_serves_only_those_roles_while_enabled(): void
    {
        $app = $this->boot();
        $catalog = $app->get(StickerCatalog::class);
        $member = $this->account(0);
        $stranger = $this->account(0);
        $boss = $this->account(0, 'admin.boss');
        $role = $member->roles[0];
        self::assertInstanceOf(Role::class, $role);

        $pack = $this->pack('Members', [$role->id]);
        self::assertTrue($catalog->mayUse($member, $pack));
        self::assertTrue($catalog->mayUse($boss, $pack));
        self::assertFalse($catalog->mayUse($stranger, $pack));
        self::assertFalse($catalog->mayUse(null, $pack));

        $app->get(StickerPacks::class)->update($pack, 'Members', [$role->id], false);
        self::assertFalse($catalog->mayUse($member, $pack), 'a switched off pack still served');
        self::assertNotContains(
            $pack->id,
            array_map(static fn(StickerPack $p): int => $p->id, $catalog->usablePacks($member)),
        );
    }

    public function test_a_sticker_reaction_follows_the_pack_rights_and_the_switches(): void
    {
        $app = $this->boot();
        $reactions = $app->get(Reactions::class);
        $member = $this->account(0);
        $stranger = $this->account(0);
        $role = $member->roles[0];
        self::assertInstanceOf(Role::class, $role);
        $sticker = $this->sticker($this->pack('Members', [$role->id]));
        $key = StickerCatalog::keyOf($sticker->id);

        self::assertTrue($reactions->open(self::TYPE));
        self::assertTrue($reactions->accepts($member, self::TYPE, $key));
        self::assertFalse($reactions->accepts($stranger, self::TYPE, $key));
        self::assertTrue($reactions->accepts($member, self::TYPE, (string) Reactions::emojiKey('🦄')));
        self::assertFalse($reactions->accepts($member, self::TYPE, 'u1f9ff_ffff'), 'a key outside the catalogue');

        self::assertTrue($reactions->toggle($member, self::TYPE, '1', $key));
        self::assertSame([$key => 1], $reactions->counts(self::TYPE, ['1'])['1'] ?? []);
        $this->denied('key', static fn() => $reactions->toggle($stranger, self::TYPE, '1', $key));

        config()->set('discussion.reactions.stickers', false);
        self::assertFalse($reactions->accepts($member, self::TYPE, $key));
        self::assertFalse($reactions->toggle($member, self::TYPE, '1', $key), 'a standing reaction is not taken back');

        config()->set('discussion.reactions.free', false);
        self::assertFalse($reactions->open(self::TYPE));
        $this->denied('key', static fn() => $reactions->toggle(
            $member,
            self::TYPE,
            '1',
            (string) Reactions::emojiKey('🦄'),
        ));
    }

    public function test_the_admins_rules_per_type_narrow_the_keys_and_make_one_reaction_per_user(): void
    {
        $app = $this->boot();
        $reactions = $app->get(Reactions::class);
        $user = $this->account(0);
        config()->set('discussion.reactions.types', [
            ['type' => self::TYPE, 'enabled' => true, 'keys' => '👍 ❤ fire', 'exclusive' => true],
        ]);

        self::assertSame(['u1f44d', 'u2764_fe0f', 'fire'], $reactions->keys(self::TYPE));
        self::assertTrue($reactions->toggle($user, self::TYPE, '1', 'u1f44d'));
        self::assertTrue($reactions->toggle($user, self::TYPE, '1', 'fire'));
        self::assertSame(['fire' => 1], $reactions->counts(self::TYPE, ['1'])['1'] ?? []);

        config()->set('discussion.reactions.types', [['type' => self::TYPE, 'enabled' => false]]);
        self::assertSame([], $reactions->keys(self::TYPE));
        self::assertFalse($reactions->canReact($user, self::TYPE, '1'));
    }

    public function test_a_comment_takes_up_to_three_stickers_its_author_may_use_and_keeps_them_on_edit(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $packs = $app->get(StickerPacks::class);
        $author = $this->account(0);
        $role = $author->roles[0];
        self::assertInstanceOf(Role::class, $role);
        $pack = $this->pack('Members', [$role->id]);
        $own = $this->sticker($pack);
        $locked = $this->sticker($this->pack('Staff', [$this->account(0)->roles[0]->id]));

        $comment = $writer->post($author, self::TYPE, '1', 'hi ' . StickerCatalog::token($own->id));
        self::assertStringContainsString(StickerCatalog::token($own->id), $comment->body);

        $this->denied('sticker', static fn() => $writer->post(
            $author,
            self::TYPE,
            '1',
            StickerCatalog::token($locked->id),
        ));
        $four = implode(' ', array_map(fn(): string => StickerCatalog::token($this->sticker($pack)->id), range(1, 4)));
        $this->denied('sticker', static fn() => $writer->post($author, self::TYPE, '1', $four));

        $packs->update($pack, 'Members', [$role->id], false);
        $edited = $writer->edit($author, $comment, 'edited ' . StickerCatalog::token($own->id));
        self::assertStringStartsWith('edited', $edited->body, 'a sticker the comment already had was refused');

        config()->set('discussion.editor.stickers', false);
        $packs->update($pack, 'Members', [], true);
        $this->denied('sticker', static fn() => $writer->post(
            $author,
            self::TYPE,
            '1',
            StickerCatalog::token($own->id),
        ));
    }

    public function test_only_stickers_the_text_names_are_drawn_and_a_draft_shows_only_the_writers_own(): void
    {
        $app = $this->boot();
        $html = $app->get(CommentHtml::class);
        $writer = $this->account(0);
        $role = $writer->roles[0];
        self::assertInstanceOf(Role::class, $role);
        $own = $this->sticker($this->pack('Members', [$role->id]));
        $locked = $this->sticker($this->pack('Staff', [$this->account(0)->roles[0]->id]));
        $digits = implode('', array_map(
            static fn(string $d): string => '&#' . ord($d) . ';',
            str_split((string) $locked->id),
        ));

        self::assertStringNotContainsString(
            '<img',
            $html->render('[sticker:' . $digits . ']'),
            'markup assembled a token',
        );
        self::assertStringContainsString('sticker--comment', $html->render(StickerCatalog::token($locked->id)));

        $draft = $html->render(StickerCatalog::token($own->id) . ' ' . StickerCatalog::token($locked->id), $writer);
        self::assertSame(1, substr_count($draft, 'sticker--comment'));
        self::assertStringContainsString(StickerCatalog::token($locked->id), $draft);
    }

    public function test_a_row_draws_a_modules_icon_key_an_emoji_and_a_sticker(): void
    {
        $app = $this->boot();
        $reactions = $app->get(Reactions::class);
        $user = $this->account(0);
        $sticker = $this->sticker($this->pack('Open'));
        $reactions->registerSet('phpunit.vote', ['phpunit_up'], canReact: static fn(): bool => true);
        $reactions->describe('phpunit_up', 'sl.linear.like', 'Up');
        $reactions->toggle($user, 'phpunit.vote', '1', 'phpunit_up');
        $reactions->toggle($user, self::TYPE, '1', StickerCatalog::keyOf($sticker->id));
        $this->actAs($user);

        $vote = (string) view('ui::components.reactions', ['type' => 'phpunit.vote', 'id' => '1']);
        $open = (string) view('ui::components.reactions', ['type' => self::TYPE, 'id' => '1']);

        self::assertStringContainsString('<svg', $vote);
        self::assertStringContainsString('reactions__sticker', $open);
        self::assertStringContainsString('reactions__emoji', $open);
        self::assertStringNotContainsString('<script', $open, 'a row carried its script');
    }

    public function test_a_poll_shows_every_answer_with_its_label_before_anyone_votes(): void
    {
        $app = $this->boot();
        $reactions = $app->get(Reactions::class);
        $reactions->registerSet(
            'phpunit.poll',
            ['phpunit_yes', 'phpunit_no'],
            canReact: static fn(): bool => true,
            exclusive: true,
            poll: true,
        );
        $reactions->describe('phpunit_yes', 'sl.linear.like', 'Phpunit yes');
        $reactions->describe('phpunit_no', 'sl.linear.dislike', 'Phpunit no');
        $this->actAs($this->account(0));

        $poll = (string) view('ui::components.reactions', ['type' => 'phpunit.poll', 'id' => '1']);

        self::assertSame(2, substr_count($poll, 'data-wire-param-key="phpunit_'));
        self::assertStringContainsString('<span class="reactions__label">Phpunit yes</span>', $poll);
        self::assertStringContainsString('<span class="reactions__label">Phpunit no</span>', $poll);
        self::assertStringNotContainsString('reactions__add', $poll, 'a poll offered other reactions');

        $this->actAs(null);
        config()->set('auth.only_modal', true);
        $guest = (string) view('ui::components.reactions', ['type' => 'phpunit.poll', 'id' => '1']);
        config()->set('auth.only_modal', false);
        $page = (string) view('ui::components.reactions', ['type' => 'phpunit.poll', 'id' => '1']);

        self::assertSame(2, substr_count($guest, 'data-modal-open="auth-modal"'), 'a guest did not see the answers');
        self::assertSame(2, substr_count($page, '<a class="reactions__item" href="'));
        self::assertStringContainsString('<span class="reactions__label">Phpunit no</span>', $guest);
        self::assertStringNotContainsString('data-wire-action="react"', $guest . $page);
    }

    public function test_a_row_shows_catalogue_emoji_outside_the_set_and_hides_strange_keys(): void
    {
        $app = $this->boot();
        $user = $this->account(0);
        config()->set('discussion.reactions.types', [['type' => self::TYPE, 'enabled' => true, 'keys' => '👍']]);
        foreach (['u1f984', 'fire', 'phpunit_stray', 'u10ffff'] as $key) {
            db()
                ->insert('reactions')
                ->values([
                    'subject_type' => self::TYPE,
                    'subject_id' => '1',
                    'user_id' => $user->id,
                    'key' => $key,
                    'created_at' => new \DateTimeImmutable(),
                ])
                ->run();
        }

        $row = $app->get(ReactionStrip::class)->of(self::TYPE, '1', $user);

        self::assertIsArray($row);
        self::assertEqualsCanonicalizing(['u1f44d', 'u1f984', 'fire'], array_column($row['keys'], 'key'));
    }

    public function test_a_deleted_sticker_takes_its_reactions_and_files_with_it(): void
    {
        $app = $this->boot();
        $packs = $app->get(StickerPacks::class);
        $reactions = $app->get(Reactions::class);
        $user = $this->account(0);
        $sticker = $this->sticker($this->pack('Open'));
        $key = StickerCatalog::keyOf($sticker->id);
        $reactions->toggle($user, self::TYPE, '1', $key);
        $file = BASE_PATH . 'public/' . $sticker->file;
        self::assertFileExists($file);

        $packs->deleteSticker($sticker);

        self::assertSame([], $reactions->counts(self::TYPE, ['1']));
        self::assertFileDoesNotExist($file);
        self::assertNull(Sticker::findByPK($sticker->id));
    }

    public function test_an_upload_keeps_pictures_and_animation_and_refuses_the_rest(): void
    {
        $app = $this->boot();
        $packs = $app->get(StickerPacks::class);
        $pack = $this->pack('Uploads');

        [$added, $refused] = $packs->add(
            $pack,
            $this->upload($this->png(), 'still.png'),
            $this->upload($this->gif(), 'moving.gif'),
            $this->upload("<?php echo 1; ?>\n<svg onload=alert(1)>", 'evil.png'),
            $this->upload('GIF89a broken', 'broken.gif'),
        );

        self::assertSame(
            [Sticker::IMAGE, Sticker::ANIMATED],
            array_map(static fn(Sticker $s): string => $s->kind, $added),
        );
        self::assertSame([0, 1], array_map(static fn(Sticker $s): int => $s->position, $added));
        self::assertNotNull($added[1]->still, 'an animated sticker has no still frame');
        self::assertStringStartsWith('GIF89a', (string) file_get_contents(BASE_PATH . 'public/' . $added[1]->file));
        self::assertSame(['type', 'type'], $refused);
    }

    private function boot(): App
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $owner = $this->account(3);
        $app->get(CommentableRegistry::class)->register(self::TYPE, new FakeCommentable([
            '1' => $owner->id,
            '2' => $owner->id,
        ]));
        config()->set('discussion.reactions.types', []);

        return $app;
    }

    /** @param list<int> $roles */
    private function pack(string $title, array $roles = []): StickerPack
    {
        $pack = app(StickerPacks::class)->create($title, $roles);
        $this->packs[] = $pack;

        return $pack;
    }

    private function sticker(StickerPack $pack): Sticker
    {
        [$added] = app(StickerPacks::class)->add($pack, $this->upload($this->png(), 'sticker.png'));
        self::assertCount(1, $added);

        return $added[0];
    }

    private function denied(string $code, callable $run): void
    {
        try {
            $run();
            self::fail('expected a refusal: ' . $code);
        } catch (DiscussionDenied $denied) {
            self::assertSame($code, $denied->getMessage());
        }
    }

    private function upload(string $bytes, string $name): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'flute-sticker-test');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(24, 24);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 250, 105, 30));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function gif(): string
    {
        $frame = "\x21\xF9\x04\x00\x0A\x00\x00\x00\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00";
        $loop = "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";

        return "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF" . $loop . $frame . $frame . "\x3B";
    }
}
