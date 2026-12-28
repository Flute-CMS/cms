<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

use Cycle\ORM\EntityManager;
use Cycle\ORM\Transaction\RunnerInterface;
use Cycle\ORM\Transaction\StateInterface;
use Throwable;

/**
 * A deadlock ends the whole transaction, so the savepoint rollback throws and the unit of work refuses every later save; it is dropped here.
 */
final class RecoveringEntityManager extends EntityManager
{
    public function run(bool $throwException = true, ?RunnerInterface $runner = null): StateInterface
    {
        try {
            $state = parent::run($throwException, $runner);
        } catch (Throwable $e) {
            $this->clean();

            throw $e;
        }

        // `save()` answers a refused write with false and few callers read it: without this line the reason is lost.
        if (!$throwException && !$state->isSuccess()) {
            logs('database')->error('Entity not saved: ' . $state->getLastError()->getMessage(), [
                'exception' => $state->getLastError(),
            ]);
        }

        return $state;
    }
}
