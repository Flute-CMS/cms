<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Translation;

use Flute\Core\Modules\Translation\Services\PluralForms;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

final class PluralFormsTest extends FluteTestCase
{
    public function test_too_few_forms_with_a_count_given_as_text_reads_as_one_or_rest(): void
    {
        $translator = new Translator('ru');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['apples' => 'яблоко|яблок'], 'ru', 'def');

        self::assertSame('яблок', PluralForms::render($translator, 'apples', ['%count%' => '5'], 'def', 'ru'));
        self::assertSame('яблоко', PluralForms::render($translator, 'apples', ['%count%' => '1'], 'def', 'ru'));
    }

    public function test_each_locale_picks_its_own_form_and_br_counts_as_brazilian_portuguese(): void
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['n' => ':count загрузка|:count загрузки|:count загрузок'], 'ru', 'def');
        $translator->addResource('array', ['n' => ':count pobranie|:count pobrania|:count pobrań'], 'pl', 'def');
        $translator->addResource('array', ['n' => ':count download|:count downloads'], 'br', 'def');
        $pick = static fn(string $locale, int $n): string => PluralForms::render(
            $translator,
            'n',
            ['%count%' => $n, ':count' => (string) $n],
            'def',
            $locale,
        );

        self::assertSame(['1 загрузка', '2 загрузки', '5 загрузок', '21 загрузка'], [
            $pick('ru', 1),
            $pick('ru', 2),
            $pick('ru', 5),
            $pick('ru', 21),
        ]);
        self::assertSame(['1 pobranie', '3 pobrania', '5 pobrań', '22 pobrania'], [
            $pick('pl', 1),
            $pick('pl', 3),
            $pick('pl', 5),
            $pick('pl', 22),
        ]);
        self::assertSame(['0 download', '1 download', '5 downloads'], [$pick('br', 0), $pick('br', 1), $pick('br', 5)]);
    }
}
