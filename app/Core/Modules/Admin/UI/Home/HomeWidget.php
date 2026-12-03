<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home;

use Closure;
use Flute\Admin\UI\Schema\Component;

/**
 * A single contribution to a home slot. Its render closure is deferred, so a gated-out widget never pays its build cost.
 */
final class HomeWidget
{
    public const SLOT_STATUS = 'home.status';
    public const SLOT_ATTENTION = 'home.attention';
    public const SLOT_ACTIONS = 'home.actions';
    public const SLOT_FEED = 'home.feed';
    public const SLOT_HERO = 'home.hero';

    /** @var Closure():Component */
    private Closure $render;

    /**
     * @param Closure():Component $render
     * @param Closure():bool|null $when
     */
    private function __construct(
        private string $slot,
        private string $id,
        private ?string $permission,
        private int $priority,
        private ?Closure $when,
        Closure $render,
    ) {
        $this->render = $render;
    }

    /**
     * @param Closure():Component $render
     * @param Closure():bool|null $when
     */
    public static function for(
        string $slot,
        string $id,
        ?string $permission,
        int $priority,
        ?Closure $when,
        Closure $render,
    ): self {
        return new self($slot, $id, $permission, $priority, $when, $render);
    }

    /**
     * @param Closure():Component $render
     * @param Closure():bool|null $when
     */
    public static function stat(
        string $id,
        ?string $permission,
        int $priority,
        ?Closure $when,
        Closure $render,
    ): self {
        return new self(self::SLOT_STATUS, $id, $permission, $priority, $when, $render);
    }

    /**
     * @param Closure():Component $render
     * @param Closure():bool|null $when
     */
    public static function attention(
        string $id,
        ?string $permission,
        int $priority,
        ?Closure $when,
        Closure $render,
    ): self {
        return new self(self::SLOT_ATTENTION, $id, $permission, $priority, $when, $render);
    }

    /**
     * @param Closure():Component $render
     * @param Closure():bool|null $when
     */
    public static function action(
        string $id,
        ?string $permission,
        int $priority,
        ?Closure $when,
        Closure $render,
    ): self {
        return new self(self::SLOT_ACTIONS, $id, $permission, $priority, $when, $render);
    }

    /**
     * @param Closure():Component $render
     * @param Closure():bool|null $when
     */
    public static function feed(
        string $id,
        ?string $permission,
        int $priority,
        ?Closure $when,
        Closure $render,
    ): self {
        return new self(self::SLOT_FEED, $id, $permission, $priority, $when, $render);
    }

    public function slot(): string
    {
        return $this->slot;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function permission(): ?string
    {
        return $this->permission;
    }

    public function priority(): int
    {
        return $this->priority;
    }

    public function passesWhen(): bool
    {
        if ($this->when === null) {
            return true;
        }

        return (bool) ( $this->when )();
    }

    public function render(): Component
    {
        return ( $this->render )();
    }
}
