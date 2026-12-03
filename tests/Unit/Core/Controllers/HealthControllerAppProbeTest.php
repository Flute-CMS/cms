<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Controllers;

use Flute\Core\Controllers\HealthController;
use Flute\Tests\Support\FluteTestCase;

final class HealthControllerAppProbeTest extends FluteTestCase
{
    public function test_without_a_database_the_probe_answers_503_and_says_nothing(): void
    {
        $response = ( new HealthController() )->app();

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('', (string) $response->getContent());
    }
}
