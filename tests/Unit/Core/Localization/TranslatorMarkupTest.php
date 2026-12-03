<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Localization;

use Flute\Tests\Support\FluteTestCase;

final class TranslatorMarkupTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once BASE_PATH . 'tools/i18n/markup.php';
    }

    public function test_a_button_keeps_its_name_and_target_while_its_label_is_translated(): void
    {
        $english = 'The button is malformed. Format: {{button:Text|link}}';

        self::assertTrue(keepsMarkup($english, 'O botão está malformado. Formato: {{button:Texto|link}}'));
        self::assertTrue(keepsMarkup('{{button:Open the site|{url}}}', '{{button:Otwórz stronę|{url}}}'));
        self::assertFalse(keepsMarkup($english, 'Formato: {{button:Texto|enlace}}'));
        self::assertFalse(keepsMarkup($english, 'Formato: {{knopf:Texto|link}}'));
        self::assertFalse(keepsMarkup($english, 'Formato: Texto, link'));
    }

    public function test_a_variable_inside_a_button_label_must_survive(): void
    {
        self::assertTrue(keepsMarkup('{{button:Pay {amount}|{url}}}', '{{button:Zapłać {amount}|{url}}}'));
        self::assertFalse(keepsMarkup('{{button:Pay {amount}|{url}}}', '{{button:Zapłać|{url}}}'));
    }

    public function test_placeholders_tags_and_entities_outside_a_button_are_compared_as_before(): void
    {
        self::assertTrue(keepsMarkup('Hello, :name! <b>{count}</b>&nbsp;%s', '%s&nbsp;<b>{count}</b> Привет, :name!'));
        self::assertFalse(keepsMarkup('Hello, :name', 'Привет'));
        self::assertFalse(keepsMarkup('<b>Bold</b>', 'Жирный'));
        self::assertFalse(keepsMarkup('Total %count%', 'Итого'));
        self::assertTrue(keepsMarkup('%count% item|%count% items', '%count% plik|%count% pliki|%count% plików'));
        self::assertTrue(keepsMarkup('Time: 12:30', 'Время: 12:30'));
    }
}
