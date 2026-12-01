<?php

declare(strict_types = 1);

namespace Flute\Core\Exceptions;

use Exception;

class ForcedRedirectException extends Exception
{
    protected string $url;

    protected int $statusCode;

    public function __construct(string $url, int $statusCode = 302)
    {
        $this->url = $url;
        $this->statusCode = $statusCode;
        parent::__construct("Forced redirect to {$url}");
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}
