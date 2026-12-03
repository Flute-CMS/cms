<?php

declare(strict_types = 1);

namespace Flute\Core\Traits;

use Monolog\Logger;

trait LoggerTrait
{
    protected Logger $logger;

    public function setLogger(Logger $logger): self
    {
        $this->logger = $logger;

        return $this;
    }

    public function getLogger(): Logger
    {
        return $this->logger;
    }
}
