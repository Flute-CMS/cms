<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;

final class FluteRequestInputTest extends FluteTestCase
{
    public function test_filled_treats_zero_values_as_present_input(): void
    {
        $request = FluteRequest::create('/users?page=0&enabled=0', 'POST', [
            'active' => false,
            'empty' => '',
        ]);

        self::assertTrue($request->filled('page'));
        self::assertTrue($request->filled('enabled'));
        self::assertTrue($request->filled('active'));
        self::assertFalse($request->filled('empty'));
        self::assertFalse($request->filled('missing'));
    }

    public function test_ip_is_a_string_when_the_server_gave_no_address(): void
    {
        $request = FluteRequest::create('/');
        $request->server->remove('REMOTE_ADDR');

        self::assertSame('0.0.0.0', $request->ip());
    }

    public function test_only_and_except_are_symmetric_for_dot_notation(): void
    {
        $request = FluteRequest::create('/settings', 'POST', [
            'form' => [
                'a' => 1,
                'b' => 2,
            ],
            'page' => '0',
        ]);

        self::assertSame(['form' => ['a' => 1]], $request->only('form.a'));
        self::assertSame(
            [
                'form' => [
                    'b' => 2,
                ],
                'page' => '0',
            ],
            $request->except('form.a'),
        );
    }

    public function test_json_body_is_available_through_input_and_all(): void
    {
        $request = FluteRequest::create(
            '/api/users?page=2',
            'POST',
            ['form' => ['name' => 'Post']],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            '{"form":{"name":"Json"},"enabled":false,"zero":0}',
        );

        self::assertTrue($request->isJson());
        self::assertSame('Json', $request->input('form.name'));
        self::assertFalse($request->input('enabled'));
        self::assertSame(0, $request->input('zero'));
        self::assertSame('Json', $request->all()['form']['name']);
        self::assertSame('2', $request->all()['page']);
    }

    public function test_malformed_json_body_does_not_destroy_valid_form_and_query_input(): void
    {
        $request = FluteRequest::create(
            '/api/users?filter%5Bstatus%5D=active',
            'POST',
            [
                'filter' => [
                    'role' => 'admin',
                ],
                'profile' => [
                    'name' => 'Form',
                ],
            ],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json; charset=utf-8'],
            '{"profile":{"name":"Json"',
        );

        self::assertTrue($request->isJson());
        self::assertSame('active', $request->input('filter.status'));
        self::assertSame('admin', $request->input('filter.role'));
        self::assertSame('Form', $request->input('profile.name'));
        self::assertSame(
            [
                'status' => 'active',
                'role' => 'admin',
            ],
            $request->input('filter'),
        );
    }

    public function test_nested_arrays_from_query_form_and_json_are_merged_recursively(): void
    {
        $request = FluteRequest::create(
            '/api/users?filter%5Bstatus%5D=active',
            'POST',
            [
                'filter' => [
                    'role' => 'admin',
                ],
                'profile' => [
                    'name' => 'Form',
                    'timezone' => 'UTC',
                ],
            ],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            '{"profile":{"name":"Json"},"filter":{"page":2}}',
        );

        self::assertSame(
            [
                'status' => 'active',
                'role' => 'admin',
                'page' => 2,
            ],
            $request->input('filter'),
        );
        self::assertSame('Json', $request->input('profile.name'));
        self::assertSame('UTC', $request->input('profile.timezone'));
    }

    public function test_list_arrays_are_replaced_by_later_input_layer_instead_of_index_merged(): void
    {
        $request = FluteRequest::create(
            '/api/users?ids%5B0%5D=1&ids%5B1%5D=2',
            'POST',
            [
                'ids' => ['3'],
            ],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            '{"ids":[4,5]}',
        );

        self::assertSame([4, 5], $request->input('ids'));
    }

    public function test_bearer_token_parsing_is_case_insensitive_and_trims_outer_spaces(): void
    {
        $request = FluteRequest::create(
            '/api',
            'GET',
            [],
            [],
            [],
            [
                'HTTP_AUTHORIZATION' => '  bearer   token-value  ',
            ],
        );

        self::assertSame('token-value', $request->getAuthorizationBearerToken());
        self::assertNull(
            FluteRequest::create(
                '/api',
                'GET',
                [],
                [],
                [],
                [
                    'HTTP_AUTHORIZATION' => 'Basic token-value',
                ],
            )->getAuthorizationBearerToken(),
        );
    }
}
