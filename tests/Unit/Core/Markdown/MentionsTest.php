<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Markdown;

use Flute\Core\Markdown\Mentions;
use Flute\Tests\Support\FluteTestCase;

final class MentionsTest extends FluteTestCase
{
    public function test_logins_are_found_once_in_order_and_capped(): void
    {
        self::assertSame(
            ['Bob', 'ann_1'],
            Mentions::extract(10, 'hi @Bob and @ann_1.', 'again @bob, mail me@example.test'),
        );
        self::assertSame(['Bob'], Mentions::extract(1, '@Bob @ann_1'));
        self::assertSame([], Mentions::extract(0, '@Bob'));
    }

    public function test_plain_text_is_escaped_and_unknown_logins_stay_as_written(): void
    {
        self::assertSame("&lt;b&gt;hi&lt;/b&gt; @nobody<br>\nbye", (string) Mentions::plain("<b>hi</b> @nobody\nbye"));
    }
}
