<?php

namespace Flute\Tests\Unit\Studio;

use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Studio\Comments\CommentRules;
use Flute\Core\Modules\Studio\Comments\CommentStore;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Wire\StudioCommentsSurface;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;

/** Canvas comments: what a comment may hold, who may mention whom, and who may touch the surface. */
final class StudioCommentsTest extends FluteTestCase
{
    private static function context(array $granted): PageContext
    {
        return new PageContext([], [], static fn(array $asked): bool => array_diff($asked, $granted) === []);
    }

    public function test_every_action_needs_the_studio_edit_right(): void
    {
        $surface = new StudioCommentsSurface(new CommentStore());
        $registry = $surface->actions(PageContext::permissive());

        self::assertSame(StudioCommentsSurface::ACTIONS, array_keys($registry->all()));

        foreach (StudioCommentsSurface::ACTIONS as $action) {
            $descriptor = $registry->get($action);

            self::assertNotNull($descriptor);
            self::assertSame([EditTarget::PERMISSION], $descriptor->permissions(), $action);
            self::assertFalse($descriptor->isAuthorized(self::context([])), $action);
            self::assertFalse($descriptor->isAuthorized(self::context([EditTarget::THEME])), $action);
            self::assertTrue($descriptor->isAuthorized(self::context([EditTarget::PERMISSION])), $action);
        }
    }

    public function test_surface_is_closed_without_the_right(): void
    {
        $surface = new StudioCommentsSurface(new CommentStore());

        self::assertFalse($surface->authorize(self::context([])));
        self::assertFalse($surface->authorize(self::context(['sections.publish'])));
        self::assertTrue($surface->authorize(self::context([EditTarget::PERMISSION])));
    }

    public function test_only_the_author_removes_a_comment(): void
    {
        self::assertTrue(CommentRules::mayRemove(7, 7));
        self::assertFalse(CommentRules::mayRemove(7, 8));
        self::assertFalse(CommentRules::mayRemove(null, 7), 'a comment of a deleted user stays');
        self::assertFalse(CommentRules::mayRemove(0, 0));
    }

    public function test_body_is_trimmed_and_bounded(): void
    {
        self::assertSame("a\nb", CommentRules::body("  a\r\nb  "));

        foreach (['', '   ', null, ['x'], str_repeat('я', CommentRules::MAX_BODY + 1)] as $bad) {
            try {
                CommentRules::body($bad);
                self::fail('accepted ' . var_export($bad, true));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }

        self::assertSame(
            CommentRules::MAX_BODY,
            mb_strlen(CommentRules::body(str_repeat('я', CommentRules::MAX_BODY))),
        );
    }

    public function test_page_is_a_bare_site_path(): void
    {
        self::assertSame('/', CommentRules::page('/'));
        self::assertSame('/rules', CommentRules::page('/rules?studio=1#x'));

        foreach (['', 'rules', 'https://evil.test', null, "/a\nb", '/' . str_repeat('a', 200)] as $bad) {
            try {
                CommentRules::page($bad);
                self::fail('accepted ' . var_export($bad, true));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_block_id_and_pin_are_sanitised(): void
    {
        self::assertSame('s_ab12', CommentRules::block('s_ab12'));
        self::assertSame(0, CommentRules::pin(-40));
        self::assertSame(1000, CommentRules::pin(4000));
        self::assertSame(501, CommentRules::pin('500.6'));
        self::assertSame(0, CommentRules::pin('left'));

        $this->expectException(InvalidArgumentException::class);
        CommentRules::block('"><script>');
    }

    public function test_mentions_reach_only_studio_editors_and_never_the_author(): void
    {
        $allowed = [2, 3, 4];

        self::assertSame([3, 4], CommentRules::mentions([3, 4, 4, 99, 'x', -1], $allowed, 2));
        self::assertSame([3], CommentRules::mentions('[3, 2]', $allowed, 2), 'JSON from the composer');
        self::assertSame([], CommentRules::mentions('not json', $allowed, 1));
        self::assertCount(CommentRules::MAX_MENTIONS, CommentRules::mentions(range(1, 40), range(1, 40), 0));
    }

    public function test_status_filter_falls_back_to_open(): void
    {
        self::assertSame('resolved', CommentRules::status('resolved'));
        self::assertSame('all', CommentRules::status('all'));
        self::assertSame('open', CommentRules::status('deleted'));
        self::assertSame('open', CommentRules::status(null));
    }
}
