<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\UI;

use Flute\Tests\Support\FluteTestCase;

/**
 * Kit sheet pairs are kept apart on purpose (each owns its custom-property namespace); this pins their parity.
 */
final class KitStylesheetParityTest extends FluteTestCase
{
    private const KIT = '/app/Core/UI/Resources/assets/kit/css/components/';

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: int}>
     */
    public static function pairs(): array
    {
        return [
            // file a, file b, token a, token b, allowed differing lines
            'input/textarea' => ['input.css', 'textarea.css', 'input', 'textarea', 4],
            'date pickers' => ['date-picker.css', 'date-range-picker.css', 'date-picker', 'date-range-picker', 8],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pairs')]
    public function test_pair_stays_in_sync(string $a, string $b, string $tokenA, string $tokenB, int $allowed): void
    {
        $root = dirname(__DIR__, 4) . self::KIT;
        $left = str_replace($tokenA, 'X', (string) file_get_contents($root . $a));
        $right = str_replace($tokenB, 'X', (string) file_get_contents($root . $b));

        $diff = 0;
        $leftLines = explode("\n", $left);
        $rightLines = explode("\n", $right);

        foreach (array_diff($leftLines, $rightLines) as $line) {
            if (trim($line) !== '') {
                $diff++;
            }
        }

        foreach (array_diff($rightLines, $leftLines) as $line) {
            if (trim($line) !== '') {
                $diff++;
            }
        }

        self::assertLessThanOrEqual(
            $allowed,
            $diff,
            $a . ' and ' . $b . ' drifted apart (' . $diff . ' differing lines): a fix landed in one of them only.',
        );
    }
}
