<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Forms;

use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Tests\Support\FluteTestCase;

final class FormMarkupTest extends FluteTestCase
{
    public function test_a_form_keeps_its_fields_and_posts_without_an_address(): void
    {
        $clean = ComponentMarkup::clean(
            '<form data-lx-form="contact" action="https://evil.test" method="get" target="_blank" enctype="multipart/form-data" onsubmit="steal()">'
            . '<label for="c-name">Имя</label><input id="c-name" name="name" required maxlength="80" placeholder="Имя" autocomplete="name">'
            . '<input type="email" name="email"><textarea name="message" rows="4"></textarea>'
            . '<select name="topic"><option value="a">A</option></select>'
            . '<label><input type="checkbox" name="agree" value="yes" required> Да</label>'
            . '<button data-lx-submit>Отправить</button><p data-lx-form-done hidden>Спасибо</p><p data-lx-form-error hidden>Нет</p>'
            . '</form>',
        );

        self::assertSame(
            '<form data-lx-form="contact" method="post"><label for="c-name">Имя</label><input id="c-name" name="name" required maxlength="80" placeholder="Имя" autocomplete="name">'
            . '<input type="email" name="email"><textarea name="message" rows="4"></textarea>'
            . '<select name="topic"><option value="a">A</option></select>'
            . '<label><input type="checkbox" name="agree" value="yes" required> Да</label>'
            . '<button data-lx-submit type="submit">Отправить</button><p data-lx-form-done hidden>Спасибо</p><p data-lx-form-error hidden>Нет</p>'
            . '</form>',
            $clean,
        );
    }

    public function test_hostile_fields_are_dropped(): void
    {
        $clean = ComponentMarkup::clean(
            '<form data-lx-form="f">'
            . '<input type="password" name="p"><input type="file" name="f"><input type="hidden" name="h">'
            . '<input type="submit" name="s"><input type="image" name="i" src="/x.png">'
            . '<input name="__proto__"><input name="Name"><input>'
            . '<input name="ok" formaction="https://evil.test" formmethod="get" onfocus="x()" form="other">'
            . '<input id="flute" name="clobber"><input name="limit" maxlength="99999">'
            . '</form>',
        );

        self::assertSame(
            '<form data-lx-form="f" method="post"><input name="ok"><input name="clobber"><input name="limit"></form>',
            $clean,
        );
    }

    public function test_fields_outside_a_form_and_forms_without_a_name_go(): void
    {
        self::assertSame(
            '',
            ComponentMarkup::clean('<input name="a" form="contact"><select name="s"></select><option>x</option>'),
        );
        self::assertSame(
            '',
            ComponentMarkup::clean('<form><input name="x"></form><form data-lx-form="Bad Name"></form>'),
        );
        self::assertSame(
            '<button data-lx-submit type="button">x</button>',
            ComponentMarkup::clean('<button data-lx-submit>x</button>'),
        );
    }

    public function test_a_form_never_ends_up_inside_another(): void
    {
        $clean = ComponentMarkup::clean(
            '<form data-lx-form="a"><div><form data-lx-form="b"><input name="x"></form></div><input name="y"></form>',
        );

        self::assertSame(0, preg_match('/<form[^>]*>(?:(?!<\/form>).)*<form/s', $clean), $clean);
    }

    public function test_only_twelve_fields_are_kept(): void
    {
        $fields = implode('', array_map(static fn(int $i): string => '<input name="f' . $i . '">', range(1, 13)));
        $clean = ComponentMarkup::clean('<form data-lx-form="many">' . $fields . '</form>');

        self::assertSame(12, substr_count($clean, '<input'));
        self::assertStringNotContainsString('name="f13"', $clean);
    }

    public function test_the_lint_hears_every_drop(): void
    {
        $seen = [];
        ComponentMarkup::clean(
            '<form data-lx-form="f" action="/x"><input type="file" name="f"><input name="a" formaction="/y"></form>',
            [],
            static function (\DOMElement $el, string $why, ?string $attr) use (&$seen): void {
                $seen[] = $el->tagName . ':' . $why . ':' . (string) $attr;
            },
        );

        self::assertSame(['form:attribute:action', 'input:tag:', 'input:attribute:formaction'], $seen);
    }
}
