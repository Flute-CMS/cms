<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Currency\Support\NormalizesCurrencyInput;
use Flute\Admin\Support\SelectedIdNormalizer;
use Flute\Tests\Support\FluteTestCase;

/**
 * Exercises the protected helpers of NormalizesCurrencyInput and SelectedIdNormalizer through a thin probe:
 * rate mode is `auto` only for the literal, gateway and bulk ids are positive ints or digit strings (bulk de-duped),
 * preset amounts are comma-split, trimmed and non-empty.
 */
final class CurrencyInputNormalizationTest extends FluteTestCase
{
    public function test_rate_mode_defaults_to_manual_for_malformed_input(): void
    {
        $probe = $this->probe();

        self::assertSame('manual', $probe->rateMode(['auto']));
        self::assertSame('manual', $probe->rateMode(' manual '));
        self::assertSame('auto', $probe->rateMode('auto'));
    }

    public function test_gateway_ids_reject_partial_numeric_and_nested_values(): void
    {
        $probe = $this->probe();

        self::assertSame([7, 8], $probe->gatewayIds(['7', '7.9', '../8', '8', ['9'], 0, -1, 'abc']));
    }

    public function test_preset_amounts_keep_positive_numbers_only_without_type_error(): void
    {
        $probe = $this->probe();

        self::assertSame([100.0, 200.0], $probe->presetAmounts(['100', '200']));
        self::assertSame([100.0, 2.5], $probe->presetAmounts(['100', ['300'], 'abc', '0', '-5', '2,5']));
        self::assertNull($probe->presetAmounts([]));
        self::assertNull($probe->presetAmounts(new \stdClass()));
        self::assertSame([100.0, 250.0], $probe->presetAmounts(' 100, ,250 '));
    }

    public function test_bulk_ids_reject_nested_arrays_partial_numbers_and_zero(): void
    {
        self::assertSame([5, 8], SelectedIdNormalizer::normalize(['5', ['6'], '7abc', 0, 8, '08']));
    }

    private function probe(): object
    {
        return new class {
            use NormalizesCurrencyInput;

            /**
             * @return array<int,int>
             */
            public function gatewayIds(mixed $value): array
            {
                return $this->normalizeGatewayIds($value);
            }

            public function rateMode(mixed $value): string
            {
                return $this->normalizeRateMode($value);
            }

            /**
             * @return array<int,string>|null
             */
            public function presetAmounts(mixed $value): ?array
            {
                return $this->normalizePresetAmounts($value);
            }
        };
    }
}
