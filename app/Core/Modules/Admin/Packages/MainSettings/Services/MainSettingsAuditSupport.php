<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services;

final class MainSettingsAuditSupport
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = [
        'password',
        'flute_key',
        'security_token',
        'steam_api',
        'secret',
        'token',
    ];

    /**
     * @param array<string,scalar|null> $before
     * @param array<string,scalar|null> $after
     *
     * @return list<string>
     */
    public function changedKeys(array $before, array $after): array
    {
        $changed = [];
        foreach ($after as $key => $value) {
            if (!array_key_exists($key, $before)) {
                $changed[] = $key;
                continue;
            }
            if ($before[$key] !== $value) {
                $changed[] = $key;
            }
        }

        sort($changed);

        return $changed;
    }

    /**
     * @param list<string> $keys
     *
     * @return list<string>
     */
    public function redactSensitiveKeys(array $keys): array
    {
        $redacted = [];
        foreach ($keys as $key) {
            $lower = strtolower($key);
            $isSensitive = false;
            foreach (self::SENSITIVE_KEYS as $sensitive) {
                if ($lower === $sensitive || str_contains($lower, $sensitive)) {
                    $isSensitive = true;
                    break;
                }
            }
            $redacted[] = $isSensitive ? $key . ':[redacted]' : $key;
        }

        return $redacted;
    }
}
