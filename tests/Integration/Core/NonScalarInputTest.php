<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Http\ExceptionHandler;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NonScalarInputTest extends IntegrationTestCase
{
    public function test_a_list_where_a_scalar_is_read_answers_400(): void
    {
        $handler = $this->bootApp()->get(ExceptionHandler::class);
        $request = FluteRequest::create('/?page[]=1');

        try {
            $request->query->get('page');
            self::fail('The list was read as a scalar.');
        } catch (BadRequestException $e) {
            self::assertSame(400, $handler->render($e)->getStatusCode());
        }
    }
}
