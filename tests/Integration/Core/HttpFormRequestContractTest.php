<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Debug\Exception\FluteExceptionPageRenderer;
use Flute\Core\Http\ContentNegotiator;
use Flute\Core\Http\DebugExceptionRenderer;
use Flute\Core\Http\ExceptionHandler;
use Flute\Core\Http\Exceptions\ValidationException;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Integration\Core\Fixtures\IntegrationForbiddenFormRequest;
use Flute\Tests\Integration\Core\Fixtures\IntegrationStoreFormRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HttpFormRequestContractTest extends IntegrationTestCase
{
    public function test_validation_exception_renders_422_json_error_envelope(): void
    {
        [, $handler] = $this->bindJsonRequest('/api/items', 'POST');

        $response = $handler->render(new ValidationException(['email' => ['Email is required']]));

        self::assertSame(422, $response->getStatusCode());

        $payload = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertNull($payload['data']);
        self::assertNull($payload['meta']);
        self::assertSame('422', $payload['error']['code']);
        self::assertSame('The given data was invalid.', $payload['error']['message']);
        self::assertSame(['email' => ['Email is required']], $payload['error']['details']);
    }

    public function test_form_request_resolves_container_request_and_invalid_input_becomes_422(): void
    {
        [, $handler] = $this->bindJsonRequest('/api/items', 'POST', ['title' => '', 'views' => '1']);

        try {
            ( new IntegrationStoreFormRequest() )->validate();
            self::fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $response = $handler->render($exception);
        }

        self::assertSame(422, $response->getStatusCode());

        $payload = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(['title' => ['Title is required']], $payload['error']['details']);
    }

    public function test_form_request_happy_path_returns_typed_validated_input(): void
    {
        $this->bindJsonRequest('/api/items', 'POST', [
            'title' => 'Hello',
            'views' => '15',
            'extra' => 'not covered',
        ]);

        $formRequest = ( new IntegrationStoreFormRequest() )->validate();

        self::assertSame(['title' => 'Hello', 'views' => '15'], $formRequest->validated());
        self::assertSame('Hello', $formRequest->string('title'));
        self::assertSame(15, $formRequest->int('views'));
        self::assertSame('', $formRequest->string('extra'));
    }

    public function test_unauthorized_form_request_renders_403_through_handler(): void
    {
        [, $handler] = $this->bindJsonRequest('/api/items', 'POST', ['title' => 'Hello']);

        try {
            ( new IntegrationForbiddenFormRequest() )->validate();
            self::fail('Expected HttpException was not thrown.');
        } catch (HttpException $exception) {
            $response = $handler->render($exception);
        }

        self::assertSame(403, $response->getStatusCode());
        self::assertJson((string) $response->getContent());
    }

    /**
     * @return array{0: FluteRequest, 1: ExceptionHandler}
     */
    private function bindJsonRequest(string $uri, string $method, array $parameters = []): array
    {
        $app = $this->bootApp($uri, $method);
        $request = FluteRequest::create($uri, $method, $parameters, server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $app->bind(FluteRequest::class, $request);

        return [
            $request,
            new ExceptionHandler(
                new ContentNegotiator($request),
                $request,
                new DebugExceptionRenderer(new FluteExceptionPageRenderer()),
            ),
        ];
    }
}
