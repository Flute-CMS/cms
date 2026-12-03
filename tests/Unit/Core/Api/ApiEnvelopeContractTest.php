<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Api;

use Flute\Core\Api\Envelope\ApiResponse;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pins the published /api/v1 envelope and its code/status table; a change here breaks live callers.
 */
final class ApiEnvelopeContractTest extends FluteTestCase
{
    public function test_success_body_is_exactly_data_meta_errors(): void
    {
        $body = ApiResponse::ok(['id' => 1, 'name' => 'x'])->toArray();

        self::assertSame(['data', 'meta', 'errors'], array_keys($body));
        self::assertSame(['id' => 1, 'name' => 'x'], $body['data']);
        self::assertEquals(new \stdClass(), $body['meta']);
        self::assertSame(
            '{"data":{"id":1,"name":"x"},"meta":{},"errors":[]}',
            json_encode($body),
            'Empty meta is an object on the wire.',
        );
        self::assertSame([], $body['errors']);
    }

    public function test_created_keeps_the_same_shape_with_a_201_status(): void
    {
        $response = ApiResponse::ok(['id' => 7], [], 201);

        self::assertSame(201, $response->status);
        self::assertTrue($response->isOk());
        self::assertSame(['data', 'meta', 'errors'], array_keys($response->toArray()));
    }

    public function test_paginated_body_carries_page_per_page_total_in_meta(): void
    {
        $body = ApiResponse::ok([['id' => 1]], ['page' => 2, 'per_page' => 25, 'total' => 312])->toArray();

        self::assertSame(['data', 'meta', 'errors'], array_keys($body));
        self::assertSame(['page' => 2, 'per_page' => 25, 'total' => 312], $body['meta']);
    }

    public function test_delete_payload_shape(): void
    {
        $body = ApiResponse::ok(['deleted' => true, 'id' => '7'])->toArray();

        self::assertSame(['deleted' => true, 'id' => '7'], $body['data']);
    }

    public function test_error_body_is_null_data_and_a_list_of_errors(): void
    {
        $exception = ApiException::validationFailed(['name' => ['Name is required.']]);
        $response = ApiResponse::fromException($exception);
        $body = $response->toArray();

        self::assertSame(['data', 'meta', 'errors'], array_keys($body));
        self::assertNull($body['data']);
        self::assertEquals(new \stdClass(), $body['meta']);
        self::assertFalse($response->isOk());
        self::assertSame(422, $response->status);

        self::assertArrayHasKey(0, $body['errors'], 'errors must be a list, even with a single entry.');
        self::assertSame(['code', 'message', 'details'], array_keys($body['errors'][0]));
        self::assertSame('validation_failed', $body['errors'][0]['code']);
        self::assertSame('Validation failed.', $body['errors'][0]['message']);
        self::assertSame(['errors' => ['name' => ['Name is required.']]], $body['errors'][0]['details']);
    }

    public function test_ad_hoc_error_uses_the_same_envelope(): void
    {
        $body = ApiResponse::error('server_error', 'Internal error.', 500)->toArray();

        self::assertSame(['data', 'meta', 'errors'], array_keys($body));
        self::assertSame('server_error', $body['errors'][0]['code']);
    }

    /**
     * The documented status table. A factory that changes its `code` or status
     * is a breaking v1 change and must fail here first.
     *
     * @return array<string, array{0: ApiException, 1: string, 2: int}>
     */
    public static function statusTableProvider(): array
    {
        return [
            'bad request' => [ApiException::badRequest('nope'), 'bad_request', 400],
            'invalid verification token' => [
                ApiException::invalidVerificationToken(),
                'invalid_verification_token',
                400,
            ],
            'unauthorized' => [ApiException::unauthorized(), 'unauthorized', 401],
            'invalid credentials' => [ApiException::invalidCredentials(), 'invalid_credentials', 401],
            'invalid two factor code' => [ApiException::invalidTwoFactorCode(), 'invalid_two_factor_code', 401],
            'invalid challenge' => [ApiException::invalidChallenge(), 'invalid_challenge', 401],
            'forbidden' => [ApiException::forbidden('admin.users'), 'forbidden', 403],
            'outranked' => [ApiException::outranked('role'), 'forbidden', 403],
            'insufficient_scope' => [ApiException::insufficientScope('users:write'), 'insufficient_scope', 403],
            'insufficient ability' => [ApiException::insufficientAbility('profile:read'), 'insufficient_ability', 403],
            'account not verified' => [ApiException::accountNotVerified(), 'account_not_verified', 403],
            'two factor required' => [ApiException::twoFactorRequired(), 'two_factor_required', 403],
            'registration disabled' => [ApiException::registrationDisabled(), 'registration_disabled', 403],
            'unknown resource' => [ApiException::unknownResource('nope'), 'unknown_resource', 404],
            'unknown field' => [ApiException::unknownField('nope'), 'unknown_field', 404],
            'not found' => [ApiException::notFound('User', 7), 'not_found', 404],
            'feature disabled' => [ApiException::featureDisabled('off'), 'feature_disabled', 404],
            'method not allowed' => [ApiException::methodNotAllowed('users', 'create'), 'method_not_allowed', 405],
            'token limit reached' => [ApiException::tooManyTokens(5), 'token_limit_reached', 409],
            'idempotency conflict' => [ApiException::idempotencyConflict('reuse'), 'idempotency_conflict', 409],
            'verification not required' => [
                ApiException::verificationNotRequired(),
                'verification_not_required',
                409,
            ],
            'validation failed' => [ApiException::validationFailed([]), 'validation_failed', 422],
            'not writable' => [ApiException::notWritable('id'), 'not_writable', 422],
            'sensitive field' => [ApiException::sensitive('password'), 'sensitive_field', 422],
            'unsupported value' => [ApiException::unsupportedValue('meta'), 'unsupported_value', 422],
            'too many requests' => [ApiException::tooManyRequests(), 'too_many_requests', 429],
            'link: invalid signature' => [ApiException::invalidSignature(), 'invalid_signature', 401],
            'link: charge disabled' => [ApiException::chargeDisabled(), 'charge_disabled', 403],
            'link: login disabled' => [ApiException::loginDisabled(), 'login_disabled', 403],
            'link: purchases blocked' => [ApiException::purchasesBlocked('x'), 'purchases_blocked', 403],
            'link: identity unverified' => [ApiException::identityUnverified(), 'identity_unverified', 403],
            'link: not linked' => [ApiException::notLinked(), 'not_linked', 404],
            'link: unknown menu item' => [ApiException::unknownMenuItem('x'), 'unknown_menu_item', 404],
            'link: already linked' => [ApiException::alreadyLinked(), 'already_linked', 409],
            'link: code invalid' => [ApiException::linkCodeInvalid(), 'link_code_invalid', 422],
            'link: insufficient funds' => [ApiException::insufficientFunds(1.0), 'insufficient_funds', 422],
            'link: menu item disabled' => [ApiException::menuItemDisabled('x'), 'menu_item_disabled', 422],
        ];
    }

    #[DataProvider('statusTableProvider')]
    public function test_status_code_table(ApiException $exception, string $code, int $status): void
    {
        self::assertSame($code, $exception->errorCode);
        self::assertSame($status, $exception->httpStatus);

        $response = ApiResponse::fromException($exception);

        self::assertSame($status, $response->status);
        self::assertSame($code, $response->toArray()['errors'][0]['code']);
    }
}
