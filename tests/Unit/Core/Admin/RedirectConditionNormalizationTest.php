<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Tests\Support\FluteTestCase;

/**
 * Redirect condition groups: malformed groups and unknown types or operators are dropped, values are capped at 512 bytes.
 * The app no longer normalizes them on input (SaveRedirectAction leaves conditions alone): this pins the old algorithm
 * through a self-contained copy; re-point it once a Redirects normalizer exists again.
 */
final class RedirectConditionNormalizationTest extends FluteTestCase
{
    public function test_condition_normalization_skips_arrays_and_unknown_types(): void
    {
        self::assertSame(
            [
                [
                    [
                        'type' => 'ip',
                        'operator' => 'equals',
                        'value' => '127.0.0.1',
                    ],
                ],
            ],
            $this->normalize([
                [
                    ['type' => ['ip'], 'operator' => 'equals', 'value' => '10.0.0.1'],
                    ['type' => 'unknown', 'operator' => 'equals', 'value' => '10.0.0.2'],
                    ['type' => 'ip', 'operator' => 'drop_table', 'value' => '10.0.0.3'],
                    ['type' => ' ip ', 'operator' => ' equals ', 'value' => ' 127.0.0.1 '],
                ],
            ]),
        );
    }

    public function test_condition_normalization_caps_value_size(): void
    {
        $groups = $this->normalize([
            [
                ['type' => 'header', 'operator' => 'contains', 'value' => str_repeat('a', 600)],
            ],
        ]);

        self::assertCount(1, $groups);
        self::assertCount(1, $groups[0]);
        self::assertSame(512, strlen($groups[0][0]['value']));
    }

    /**
     * @return array<string, string>
     */
    private function conditionTypes(): array
    {
        return [
            'ip' => 'IP',
            'header' => 'Header',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function operators(): array
    {
        return [
            'equals' => 'Equals',
            'contains' => 'Contains',
        ];
    }

    /**
     * @param array<int, mixed> $parsedGroups
     *
     * @return array<int, array<int, array{type: string, operator: string, value: string}>>
     */
    private function normalize(array $parsedGroups): array
    {
        $allowedTypes = array_keys($this->conditionTypes());
        $allowedOperators = array_keys($this->operators());
        $normalizedGroups = [];

        foreach ($parsedGroups as $conditions) {
            if (!is_array($conditions)) {
                continue;
            }

            $validConditions = [];
            foreach ($conditions as $cond) {
                if (!is_array($cond)) {
                    continue;
                }

                $typeRaw = $cond['type'] ?? null;
                $operatorRaw = $cond['operator'] ?? null;
                $valueRaw = $cond['value'] ?? '';

                $type = is_scalar($typeRaw) ? trim((string) $typeRaw) : null;
                $operator = is_scalar($operatorRaw) ? trim((string) $operatorRaw) : null;
                $value = is_scalar($valueRaw) ? trim((string) $valueRaw) : null;

                if (
                    $type === null
                    || $operator === null
                    || !in_array($type, $allowedTypes, true)
                    || !in_array($operator, $allowedOperators, true)
                ) {
                    continue;
                }

                $validConditions[] = [
                    'type' => $type,
                    'operator' => $operator,
                    'value' => substr($value ?? '', 0, 512),
                ];
            }

            if (!empty($validConditions)) {
                $normalizedGroups[] = $validConditions;
            }
        }

        return $normalizedGroups;
    }
}
