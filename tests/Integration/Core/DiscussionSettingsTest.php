<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\MainSettings\Handlers\SaveSectionAction;
use Flute\Admin\Packages\MainSettings\Services\CoreSettingsProvider;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Discussion\Stickers\StickerPacks;
use Flute\Core\Discussion\Wire\DiscussionSurface;
use Flute\Core\Discussion\Wire\EmojiPicker;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DiscussionSettingsTest extends IntegrationTestCase
{
    use ModerationHarness;

    private ?StickerPack $pack = null;

    protected static function ownedTables(): array
    {
        return ['sticker_packs', 'stickers'];
    }

    protected function tearDown(): void
    {
        try {
            if ($this->pack !== null) {
                app(StickerPacks::class)->delete($this->pack);
            }
            $this->dropCreated();
        } finally {
            parent::tearDown();
        }
    }

    public function test_the_section_stores_the_set_the_quick_reactions_and_the_rules_per_type(): void
    {
        $this->bootApp();

        $result = $this->save([
            '_section' => 'discussion',
            'emoji_set' => 'noto',
            'emoji_animation' => 'once',
            'reactions_default' => ['like', 'u1f525'],
            'reactions_free' => '0',
            'reaction_types' => [[
                'type' => Reactions::COMMENT,
                'enabled' => '1',
                'keys' => '👍 🔥',
                'exclusive' => '1',
            ]],
        ]);

        self::assertTrue($result->isOk(), (string) json_encode($result->operations()));
        self::assertSame(['noto', 'once', ['like', 'u1f525'], false], [
            config('discussion.emoji.set'),
            config('discussion.emoji.animation'),
            config('discussion.reactions.default'),
            config('discussion.reactions.free'),
        ]);
        $reactions = app(Reactions::class);
        self::assertSame(['u1f44d', 'u1f525'], $reactions->keys(Reactions::COMMENT));
        self::assertFalse($reactions->open(Reactions::COMMENT));

        $this->save(['_section' => 'discussion', 'emoji_set' => 'apple']);
        self::assertSame('noto', config('discussion.emoji.set'), 'a set outside the list was stored');
    }

    public function test_the_picker_shows_emoji_and_the_packs_the_viewer_may_use(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        config()->set('discussion.reactions.types', []);
        config()->set('discussion.reactions.free', true);
        $surface = $app->get(DiscussionSurface::class);
        $render =
            static fn(string $mode): ?string => $surface->renderFragment(EmojiPicker::FRAGMENT, PageContext::permissive([
                'mode' => $mode,
                'type' => Reactions::COMMENT,
            ]));
        $this->pack = app(StickerPacks::class)->create('Phpunit picker pack');
        $path = (string) tempnam(sys_get_temp_dir(), 'flute-sticker-test');
        $image = imagecreatetruecolor(16, 16);
        imagepng($image, $path);
        app(StickerPacks::class)->add($this->pack, new UploadedFile($path, 's.png', null, null, true));

        $this->actAs(null);
        self::assertNull($render(EmojiPicker::REACT), 'a guest got a picker');

        $this->actAs($this->account(0));
        $react = (string) $render(EmojiPicker::REACT);
        self::assertStringContainsString('data-picker-search', $react);
        self::assertStringContainsString('data-pick="u1f602"', $react);
        self::assertStringContainsString('Phpunit picker pack', $react);
        self::assertMatchesRegularExpression('/data-pick="sticker_\d+"/', $react);

        $insert = (string) $render(EmojiPicker::INSERT);
        self::assertMatchesRegularExpression('/data-insert="\[sticker:\d+\]"/', $insert);

        config()->set('discussion.reactions.free', false);
        self::assertNull($render(EmojiPicker::REACT), 'a closed set still offered the picker');
        config()->set('discussion.editor.emoji', false);
        config()->set('discussion.editor.stickers', false);
        self::assertNull($render(EmojiPicker::INSERT));
    }

    /** @param array<string, mixed> $input */
    private function save(array $input): ActionResult
    {
        $registry = new SettingsRegistry();
        ( new CoreSettingsProvider() )->register($registry);
        app()->bind(SettingsRegistry::class, static fn(): SettingsRegistry => $registry);

        return ( new SaveSectionAction() )(new PageContext($input, [], static fn(): bool => true));
    }
}
