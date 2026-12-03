<?php

declare(strict_types = 1);

namespace Flute\Core\Api\OpenApi;

use Flute\Core\Legal\Consents;

/**
 * Hand-written OpenAPI path items for the auth flow; the auth surface is fixed, so it is not registry-driven.
 */
final class AuthPaths
{
    private const PAT = [['personalAccessToken' => []]];

    private const PUBLIC = [];

    /** @return array<string, mixed> */
    public function all(): array
    {
        return [
            '/api/v1/auth' => ['get' => $this->op('Self-describe the auth surface', self::PUBLIC)],
            '/api/v1/auth/login' => ['post' => $this->op(
                'Log in; returns a token or a 2FA challenge',
                self::PUBLIC,
                $this->body([
                    'login' => 'string',
                    'password' => 'string',
                    'device_name' => 'string',
                    'ttl' => 'integer',
                ], ['login', 'password']),
            )],
            '/api/v1/auth/two-factor' => ['post' => $this->op('Complete a 2FA challenge', self::PUBLIC, $this->body([
                'challenge' => 'string',
                'code' => 'string',
            ], ['challenge', 'code']))],
            '/api/v1/auth/register' => ['post' => $this->op(
                'Register a new account; `legal_consent` must be true when GET /api/v1/auth lists `consent_documents`',
                self::PUBLIC,
                $this->body([
                    'email' => 'string',
                    'login' => 'string',
                    'name' => 'string',
                    'password' => 'string',
                    Consents::FIELD => 'boolean',
                ], [
                    'email',
                    'login',
                    'name',
                    'password',
                    ...( app(Consents::class)->required() === [] ? [] : [Consents::FIELD] ),
                ]),
            )],
            '/api/v1/auth/verify' => ['post' => $this->op('Verify an email token', self::PUBLIC, $this->body([
                'token' => 'string',
            ], ['token']))],
            '/api/v1/auth/verify/resend' => ['post' => $this->op(
                'Resend the verification email',
                self::PUBLIC,
                $this->body(['login' => 'string'], ['login']),
            )],
            '/api/v1/auth/me' => ['get' => $this->op('The current token owner', self::PAT)],
            '/api/v1/auth/logout' => ['post' => $this->op('Revoke the current token', self::PAT, $this->body([
                'all' => 'boolean',
            ]))],
            '/api/v1/auth/refresh' => ['post' => $this->op('Rotate the current token', self::PAT, $this->body([
                'ttl' => 'integer',
            ]))],
            '/api/v1/auth/password' => ['post' => $this->op('Change password', self::PAT, $this->body([
                'current_password' => 'string',
                'new_password' => 'string',
            ], ['current_password', 'new_password']))],
            '/api/v1/auth/social' => ['get' => $this->op('List social providers', self::PUBLIC)],
            '/api/v1/auth/session/exchange' =>
                ['post' => $this->op('Exchange a web session for a token', [['session' => []]])],
            '/api/v1/auth/tokens' => [
                'get' => $this->op('List own tokens', self::PAT),
                'post' => $this->op('Mint a child token', self::PAT, $this->body([
                    'name' => 'string',
                    'abilities' => 'array',
                ])),
            ],
            '/api/v1/auth/tokens/{id}' => [
                'delete' => $this->op('Revoke a token', self::PAT, null, [
                    ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                ]),
            ],
        ];
    }

    /**
     * @param list<array<string, mixed>> $security
     * @param array<string, mixed>|null $requestBody
     * @param list<array<string, mixed>> $parameters
     * @return array<string, mixed>
     */
    private function op(string $summary, array $security, ?array $requestBody = null, array $parameters = []): array
    {
        $op = [
            'tags' => ['Auth'],
            'summary' => $summary,
            'security' => $security,
            'responses' => [
                '200' => [
                    'description' => 'OK',
                    'content' => [
                        'application/json' => ['schema' => ['$ref' => '#/components/schemas/ApiEnvelope']],
                    ],
                ],
            ],
        ];

        if ($parameters !== []) {
            $op['parameters'] = $parameters;
        }

        if ($requestBody !== null) {
            $op['requestBody'] = $requestBody;
        }

        return $op;
    }

    /**
     * @param array<string, string> $fields name => json type
     * @param list<string> $required
     * @return array<string, mixed>
     */
    private function body(array $fields, array $required = []): array
    {
        $properties = [];
        foreach ($fields as $name => $type) {
            $properties[$name] = ['type' => $type];
        }

        $schema = ['type' => 'object', 'properties' => $properties];
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return ['required' => $required !== [], 'content' => ['application/json' => ['schema' => $schema]]];
    }
}
