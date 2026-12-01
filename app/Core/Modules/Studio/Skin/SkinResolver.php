<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

final class SkinResolver
{
    public const LAYER_CORE = 'core';

    public const LAYER_PRESET = 'preset';

    public const LAYER_PACK = 'pack';

    public const LAYER_DELTA = 'delta';

    public const REASON_MISSING_IN_BASE = 'missing_in_base';

    public function resolve(array $core, array $preset, array $pack, array $delta): array
    {
        $journal = [];

        $base = $this->apply([], $this->accept(self::LAYER_CORE, $core, $journal));
        $base = $this->apply($base, $this->accept(self::LAYER_PRESET, $preset, $journal));
        $base = $this->apply($base, $this->accept(self::LAYER_PACK, $pack, $journal));

        $user = $this->accept(self::LAYER_DELTA, $delta, $journal);

        foreach (array_keys(array_diff_key($user, $base)) as $orphan) {
            $journal[] = [
                'layer' => self::LAYER_DELTA,
                'key' => (string) $orphan,
                'reason' => self::REASON_MISSING_IN_BASE,
            ];
        }

        return [
            'values' => SkinSchema::canonical($this->apply($base, array_intersect_key($user, $base))),
            'journal' => $journal,
        ];
    }

    public function delta(array $base, array $values): array
    {
        $baseline = SkinSchema::canonical($base);
        $delta = [];

        foreach (SkinSchema::canonical($values) as $rawKey => $value) {
            $key = (string) $rawKey;

            if (!SkinSchema::isSchemeAware($key)) {
                if (!array_key_exists($key, $baseline) || $baseline[$key] !== $value) {
                    $delta[$key] = $value;
                }

                continue;
            }

            $current = array_key_exists($key, $baseline) ? SkinSchema::branch($baseline[$key]) : [];
            $changed = [];

            foreach (SkinSchema::branch($value) as $scheme => $schemeValue) {
                if (!array_key_exists($scheme, $current) || $current[$scheme] !== $schemeValue) {
                    $changed[$scheme] = $schemeValue;
                }
            }

            if ($changed !== []) {
                $delta[$key] = SkinSchema::collapse($changed);
            }
        }

        return $delta;
    }

    public function rebase(array $core, array $preset, array $pack, array $delta): array
    {
        $base = $this->resolve($core, $preset, [], [])['values'];
        $values = $this->resolve($core, $preset, [], $delta)['values'];
        $stored = $this->delta($base, $values);

        foreach (array_keys(SkinSchema::canonical($pack)) as $rawKey) {
            $key = (string) $rawKey;

            if (!array_key_exists($key, $stored) && array_key_exists($key, $values) && isset($delta[$key])) {
                $stored[$key] = $values[$key];
            }
        }

        return $stored;
    }

    public function reset(array $delta, string $key, ?string $scheme = null): array
    {
        if ($scheme === null || !array_key_exists($key, $delta) || !SkinSchema::isSchemeAware($key)) {
            unset($delta[$key]);

            return $delta;
        }

        $branch = SkinSchema::branch($delta[$key]);
        unset($branch[$scheme]);

        if ($branch === []) {
            unset($delta[$key]);

            return $delta;
        }

        $delta[$key] = SkinSchema::collapse($branch);

        return $delta;
    }

    private function accept(string $layer, array $values, array &$journal): array
    {
        $dropped = [];
        $clean = SkinSchema::sift($values, $dropped);

        foreach ($dropped as $drop) {
            if (is_array($drop)) {
                $journal[] = ['layer' => $layer] + $drop;
            }
        }

        return $clean;
    }

    private function apply(array $carry, array $values): array
    {
        foreach ($values as $rawKey => $value) {
            $key = (string) $rawKey;

            if (!SkinSchema::isSchemeAware($key)) {
                $carry[$key] = $value;

                continue;
            }

            $branch = array_key_exists($key, $carry) ? SkinSchema::branch($carry[$key]) : [];
            $carry[$key] = array_replace($branch, SkinSchema::branch($value));
        }

        return $carry;
    }
}
