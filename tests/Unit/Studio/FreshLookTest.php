<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Overrides\FreshLook;
use PHPUnit\Framework\TestCase;

final class FreshLookTest extends TestCase
{
    public function test_the_blocks_classes_are_renamed_in_the_template_and_in_its_css_alike(): void
    {
        $out = FreshLook::of(
            'socials',
            '<ul class="fs-socials__list"><li class=\'fs-socials__link {{brand}} is-icon\'><i data-icon="sl.linear.star"></i>'
            . '<span class="fs-head__title my fs-fx-50">fs-socials stays in text</span></li></ul>',
            '& .fs-socials__link:hover > .fs-head__title { color: red } &.fs-socials.fs-v-neo { gap: 0 } .fs-fill-2 { inset: 0 }',
        );

        self::assertSame(
            '<ul class="own-socials__list"><li class=\'own-socials__link {{brand}} is-icon\'><i data-icon="sl.linear.star"></i>'
            . '<span class="own-head__title my fs-fx-50">fs-socials stays in text</span></li></ul>',
            $out['template'],
        );
        self::assertSame(
            '& .own-socials__link:hover > .own-head__title { color: red } &.fs-socials.fs-v-neo { gap: 0 } .fs-fill-2 { inset: 0 }',
            $out['css'],
        );
    }

    public function test_a_template_with_its_own_classes_is_left_as_it_is(): void
    {
        $template = '<div class="own-card dc"><a class="dc__link" href="{{url}}">{{name}}</a></div>';

        self::assertSame($template, FreshLook::of('socials', $template, '')['template']);
        self::assertFalse(FreshLook::based('socials', $template));
        self::assertTrue(FreshLook::based('socials', '<div class="fs-socials__list"></div>'));
        // A dotted type: the wrapper's class has dashes.
        self::assertSame(
            '&.fs-shell-logo .own-logo{}',
            FreshLook::of('shell.logo', '', '&.fs-shell-logo .fs-logo{}')['css'],
        );
    }
}
