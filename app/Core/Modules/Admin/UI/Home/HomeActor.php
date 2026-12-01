<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home;

/**
 * Permission checks as a plain callable(string):bool, so home providers stay unit-testable without the auth subsystem.
 */
final class HomeActor
{
    /** @var callable(string):bool */
    private $can;

    /**
     * @param callable(string):bool $can
     */
    public function __construct(callable $can)
    {
        $this->can = $can;
    }

    public static function permissive(): self
    {
        return new self(static fn(string $cap): bool => true);
    }

    public function can(string $permission): bool
    {
        try {
            return ( $this->can )($permission);
        } catch (\Throwable) {
            return false;
        }
    }
}
