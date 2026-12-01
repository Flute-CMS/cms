<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use DateTimeImmutable;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\Auth\TokenAbilities;
use Flute\Core\Api\Http\Controllers\TokenApiController;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiTokenListQueryCostTest extends IntegrationTestCase
{
    use ModerationHarness;

    protected static function ownedTables(): array
    {
        return ['audit_logs'];
    }

    public function test_the_authenticated_token_list_reads_the_owner_tokens_once_and_prunes_expired(): void
    {
        $path = '/api/v1/auth/tokens';
        $app = $this->bootApp($path);
        $app->get(DatabaseConnection::class)->getOrm();
        $router = $app->get(RouterInterface::class);
        $router->registerAttributeRoutesFromClass(TokenApiController::class);
        $owner = $this->account(0);
        $stranger = $this->account(0);
        $tokens = $app->get(PersonalAccessTokenService::class);

        try {
            $manager = $tokens->issue($owner, 'Current token', [TokenAbilities::TOKENS_MANAGE]);
            $other = $tokens->issue($owner, 'Older token');
            $expired = $tokens->issue($owner, 'Expired token');
            $foreign = $tokens->issue($stranger, 'Foreign token');
            $other->token->createdAt = new DateTimeImmutable('-1 day');
            $other->token->saveOrFail();
            $expired->token->expiresAt = new DateTimeImmutable('-1 minute');
            $expired->token->saveOrFail();

            $request = FluteRequest::create($path, 'GET', server: [
                'HTTP_AUTHORIZATION' => 'Bearer ' . $manager->plainTextToken,
            ]);
            $app->bind(FluteRequest::class, $request);
            $data = [];
            $queries = $this->queriesOf(static function () use ($router, $request, &$data): void {
                $response = $router->dispatch($request);
                self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
                $data = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
            });

            self::assertSame([$manager->token->id, $other->token->id], array_column($data['data'], 'id'));
            self::assertSame([TokenAbilities::TOKENS_MANAGE], $data['data'][0]['abilities']);
            self::assertNull(PersonalAccessToken::findByPK($expired->token->id));
            self::assertNotNull(PersonalAccessToken::findByPK($foreign->token->id));
            $reads = array_filter(
                $queries,
                static fn(string $query): bool => (
                    str_contains($query, 'SELECT') && str_contains($query, 'personal_access_tokens')
                ),
            );
            self::assertCount(2, $reads);
        } finally {
            $this->dropCreated();
        }
    }
}
