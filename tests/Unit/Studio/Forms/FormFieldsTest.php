<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Forms;

use Flute\Core\Modules\Studio\Components\Forms\FormFields;
use Flute\Core\Modules\Studio\Components\Forms\FormInput;
use Flute\Tests\Support\FluteTestCase;

final class FormFieldsTest extends FluteTestCase
{
    private const BLOCK =
        '<section data-fs-id="c_1"><h2>Связаться</h2>'
            . '<form data-lx-form="contact" method="post">'
            . '<label for="c-name">Имя *</label><input id="c-name" name="name" required maxlength="20">'
            . '<input type="email" name="email" placeholder="Почта" required>'
            . '<label>Тема <select name="topic"><option value="q">Вопрос</option><option value="7">Заявка</option></select></label>'
            . '<textarea name="message" aria-label="Сообщение"></textarea>'
            . '<label><input type="checkbox" name="agree" required> Согласен</label>'
            . '<input type="tel" name="phone"><input name="name">'
            . '</form></section>';

    public function test_the_fields_come_from_the_markup(): void
    {
        $form = FormFields::of(self::BLOCK, 'contact');

        self::assertNotNull($form);
        self::assertSame('Связаться', $form['title']);
        self::assertSame(
            ['name', 'email', 'topic', 'message', 'agree', 'phone'],
            array_column($form['fields'], 'name'),
        );
        self::assertSame(
            ['Имя', 'Почта', 'Тема', 'Сообщение', 'Согласен', 'phone'],
            array_column($form['fields'], 'label'),
        );
        self::assertSame(20, $form['fields'][0]['max']);
        self::assertSame(['q' => 'Вопрос', '7' => 'Заявка'], $form['fields'][2]['options']);
        self::assertNull(FormFields::of(self::BLOCK, 'other'));
        self::assertNull(FormFields::of(self::BLOCK, '__proto__'));
    }

    public function test_unknown_fields_are_dropped_and_values_are_checked(): void
    {
        $fields = FormFields::of(self::BLOCK, 'contact')['fields'] ?? [];

        $ok = FormInput::check($fields, [
            'name' => ' Артём ',
            'email' => 'a@b.ru',
            'topic' => '7',
            'agree' => 'on',
            'admin' => '1',
            'message' => ['x'],
        ]);
        self::assertSame([], $ok['errors']);
        self::assertSame(
            ['name' => 'Артём', 'email' => 'a@b.ru', 'topic' => '7', 'message' => '', 'agree' => '1', 'phone' => ''],
            $ok['values'],
        );

        $bad = FormInput::check($fields, [
            'name' => str_repeat('я', 21),
            'email' => 'not-mail',
            'topic' => 'zzz',
            'phone' => 'call me',
        ]);
        self::assertSame(
            ['name' => 'too_long', 'email' => 'email', 'topic' => 'choice', 'agree' => 'unchecked', 'phone' => 'tel'],
            $bad['errors'],
        );
    }

    public function test_all_values_together_are_capped(): void
    {
        $fields = [];
        foreach (['a', 'b', 'c', 'd'] as $name) {
            $fields[] = [
                'name' => $name,
                'type' => 'textarea',
                'required' => false,
                'max' => 2000,
                'label' => $name,
                'options' => [],
                'checked' => '',
            ];
        }

        $long = str_repeat('x', 1600);

        self::assertTrue(FormInput::check($fields, ['a' => $long, 'b' => $long, 'c' => $long, 'd' => $long])['total']);
        self::assertFalse(FormInput::check($fields, ['a' => $long, 'b' => $long, 'c' => $long])['total']);
    }
}
