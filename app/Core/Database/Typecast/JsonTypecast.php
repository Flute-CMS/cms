<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Typecast;

use Cycle\Database\DatabaseInterface;
use Cycle\ORM\Parser\CastableInterface;
use Cycle\ORM\Parser\Typecast;
use Cycle\ORM\Parser\UncastableInterface;

/**
 * Project-wide ORM typecast: a graceful json rule (malformed JSON reads as [] instead of throwing) on top of Cycle's default typecast.
 * Inert for every role until a column opts in with typecast: 'json'.
 */
final class JsonTypecast implements CastableInterface, UncastableInterface
{
    private Typecast $inner;

    /** @var array<non-empty-string, true> Columns handled by the graceful json rule. */
    private array $jsonColumns = [];

    /** @param non-empty-string $role */
    public function __construct(string $role, DatabaseInterface $database)
    {
        $this->inner = new Typecast($role, $database);
    }

    /**
     * @param array<non-empty-string, mixed> $rules
     * @return array<non-empty-string, mixed>
     */
    public function setRules(array $rules): array
    {
        foreach ($rules as $key => $rule) {
            if ($rule === 'json') {
                $this->jsonColumns[$key] = true;
                unset($rules[$key]);
            }
        }

        return $this->inner->setRules($rules);
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public function cast(array $data): array
    {
        foreach ($this->jsonColumns as $key => $_) {
            if (!array_key_exists($key, $data) || $data[$key] === null) {
                continue;
            }

            $value = $data[$key];

            if (is_array($value)) {
                continue;
            }

            $decoded = is_string($value) ? json_decode($value, true) : null;
            $data[$key] = is_array($decoded) ? $decoded : [];
        }

        return $this->inner->cast($data);
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public function uncast(array $data): array
    {
        foreach ($this->jsonColumns as $key => $_) {
            if (!array_key_exists($key, $data) || $data[$key] === null) {
                continue;
            }

            if (is_array($data[$key])) {
                // One bad byte (a driver error, a game-server nickname) must not null the whole column.
                $encoded = json_encode(
                    $data[$key],
                    JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_INVALID_UTF8_SUBSTITUTE
                    | JSON_PARTIAL_OUTPUT_ON_ERROR,
                );
                $data[$key] = $encoded === false ? null : $encoded;
            }
        }

        return $this->inner->uncast($data);
    }
}
