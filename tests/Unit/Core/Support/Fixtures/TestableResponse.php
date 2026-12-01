<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support\Fixtures;

use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\Response;

final class TestableResponse extends Response
{
    public static ?FluteRequest $request = null;

    protected function currentRequestMethod(): string
    {
        return self::$request?->getMethod() ?? 'GET';
    }
}
