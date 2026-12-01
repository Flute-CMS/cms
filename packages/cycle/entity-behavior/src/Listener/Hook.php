<?php

declare(strict_types=1);

namespace Cycle\ORM\Entity\Behavior\Listener;

use Cycle\ORM\Entity\Behavior\Attribute\Listen;
use Cycle\ORM\Entity\Behavior\Event\Mapper\QueueCommand;

final class Hook
{
    /** @var callable|array|string */
    private $callable;

    public function __construct(
        callable|array|string $callable,
        private array $events,
    ) {
        $this->callable = $callable;
    }

    #[Listen(QueueCommand::class)]
    public function __invoke(QueueCommand $event): void
    {
        if (!\in_array($event::class, $this->events, true)) {
            return;
        }

        if (\is_callable($this->callable)) {
            \call_user_func($this->callable, $event);
        }
    }
}
