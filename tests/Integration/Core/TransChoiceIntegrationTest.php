<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * trans_choice() picks the plural form by the locale's own rule: three forms for Russian, two for English, and a two-form string works in a three-form language.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TransChoiceIntegrationTest extends IntegrationTestCase
{
    public function test_forms_follow_the_locale(): void
    {
        $this->bootApp();

        translation()->overrideWith(static fn(string $locale): array => match ($locale) {
            'ru' => [
                'def.unit_days' => ':count день|:count дня|:count дней',
                'def.unit_two' => ':count штука|:count штук',
                'def.unit_one' => 'Всего: :count',
            ],
            default => [
                'def.unit_days' => ':count day|:count days',
                'def.unit_two' => ':count piece|:count pieces',
                'def.unit_one' => 'Total: :count',
            ],
        });

        $ru = static fn(string $key, int|float $n): string => trans_choice($key, $n, [], 'ru');

        foreach ([
            1 => 'день',
            21 => 'день',
            101 => 'день',
            2 => 'дня',
            4 => 'дня',
            22 => 'дня',
            0 => 'дней',
            5 => 'дней',
            11 => 'дней',
            12 => 'дней',
            14 => 'дней',
            20 => 'дней',
            111 => 'дней',
            112 => 'дней',
        ] as $n => $word) {
            self::assertSame($n . ' ' . $word, $ru('def.unit_days', $n));
        }

        self::assertSame('1 day', trans_choice('def.unit_days', 1, [], 'en'));
        self::assertSame('0 days', trans_choice('def.unit_days', 0, [], 'en'));
        self::assertSame('21 days', trans_choice('def.unit_days', 21, [], 'en'));

        self::assertSame('1 штука', $ru('def.unit_two', 1));
        self::assertSame('5 штук', $ru('def.unit_two', 5));
        self::assertSame('2 штук', $ru('def.unit_two', 2));
        self::assertSame('Всего: 5', $ru('def.unit_one', 5));
    }

    public function test_a_direct_translation_with_a_count_reads_two_forms_as_one_and_the_rest(): void
    {
        $this->bootApp();

        translation()->overrideWith(static fn(string $locale): array => (
            $locale === 'ru'
                ? [
                    'def.unit_two' => ':count штука у :name|:count штук у :name',
                    'def.unit_days' => ':count день|:count дня|:count дней',
                ] : []
        ));

        $ru = static fn(string $key, int $n): string => translation()->trans(
            $key,
            ['count' => $n, 'name' => 'Ann'],
            'ru',
        );

        self::assertSame('1 штука у Ann', $ru('def.unit_two', 1));
        self::assertSame('5 штук у Ann', $ru('def.unit_two', 5));
        self::assertSame('2 штук у Ann', $ru('def.unit_two', 2));
        self::assertSame('21 штука у Ann', $ru('def.unit_two', 21));
        self::assertSame('3 дня', $ru('def.unit_days', 3));
        self::assertSame('5 штук у Ann', trans_choice('def.unit_two', 5, ['name' => 'Ann'], 'ru'));
    }
}
