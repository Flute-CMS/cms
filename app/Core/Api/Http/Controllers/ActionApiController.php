<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Ai\Capabilities\CapabilityRegistry;
use Flute\Core\Ai\Capabilities\Exceptions\CapabilityDenied;
use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Scope\ScopeRegistry;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Support\FluteRequest;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use TypeError;

/**
 * Calls a capability method with a machine key: `POST /api/v1/actions/{capability}/{method}`.
 * Scope `actions.<capability>:read` for a method that writes nothing, `:write` otherwise; the call runs with the key's permissions.
 * A method marked `approve` needs an `Idempotency-Key` and is audited: a key has nobody to ask.
 */
final class ActionApiController extends ApiController
{
    public const PREFIX = 'actions.';

    #[Route(
        uri: '/api/v1/actions/{capability}/{method}',
        methods: ['POST'],
        name: 'api.v1.actions.call',
        middleware: ['token', 'throttle:bearer,60,60', 'idempotency'],
    )]
    public function call(FluteRequest $request, string $capability, string $method): JsonResponse
    {
        return $this->respond(function () use ($request, $capability, $method) {
            $registry = app(CapabilityRegistry::class);
            $target = $registry->get($capability)?->method($method);
            if ($target === null) {
                throw ApiException::unknownResource(self::PREFIX . $capability . '/' . $method);
            }
            $writes = $target->mutates();
            $this->requireScope(
                $request,
                self::PREFIX . $capability,
                $writes ? ScopeRegistry::WRITE : ScopeRegistry::READ,
            );
            if ($target->meta->approve && trim((string) $request->headers->get('Idempotency-Key', '')) === '') {
                throw ApiException::validationFailed(['Idempotency-Key' => ['required']]);
            }
            $actor = $this->actor($request);
            $args = $this->payload($request)['args'] ?? [];
            try {
                $result = $registry->call(
                    $capability,
                    $method,
                    is_array($args) ? $args : [],
                    'full',
                    static fn(string $permission): bool => $actor->hasPermission($permission),
                );
            } catch (CapabilityDenied|AccessDeniedHttpException $e) {
                throw ApiException::forbidden($e->getMessage());
            } catch (InvalidArgumentException $e) {
                throw ApiException::validationFailed(['args' => [$e->getMessage()]]);
            } catch (TypeError $e) {
                logs()->warning('api.action.type_error', ['capability' => $capability, 'error' => $e->getMessage()]);
                $name = preg_match('/Argument #\d+ \(\$(\w+)\)/', $e->getMessage(), $m) === 1 ? $m[1] : 'args';

                throw ApiException::validationFailed([$name => ['Invalid type.']]);
            }
            if ($writes) {
                app(AuditLogService::class)->record('api.action.call', 'api_key', $actor->keyId, [
                    'capability' => $capability,
                    'method' => $method,
                ]);
            }

            return ApiResponse::ok(json_decode((string) json_encode($result), true), [
                'capability' => $capability,
                'method' => $method,
                'writes' => $writes,
            ]);
        });
    }
}
