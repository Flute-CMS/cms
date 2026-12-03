<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Api\Http\Controllers\ResourceApiController;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Http\ApiActor;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * A key acts on roles and accounts with its owner's rank, as the admin does.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiRankBoundTest extends IntegrationTestCase
{
    private const OWN = 50;

    private string $prefix;

    protected static function ownedTables(): array
    {
        return ['roles', 'users'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp('/api/v1/roles/1', 'PATCH')->get(DatabaseConnection::class)->getOrm();
        $this->setAside('roles', ['id' => ['>' => 0]], 'priority', 1_000_000);
        $this->prefix = 'phpunit_rank_bound_' . bin2hex(random_bytes(3)) . '_';
    }

    protected function tearDown(): void
    {
        db()->delete('users', ['name' => ['LIKE' => $this->prefix . '%']])->run();
        db()->delete('roles', ['name' => ['LIKE' => $this->prefix . '%']])->run();
        parent::tearDown();
    }

    public function test_a_key_edits_and_moves_only_roles_below_its_owner(): void
    {
        $owner = $this->user('owner', $this->role('own', self::OWN));
        $low = $this->role('low', 10);
        $high = $this->role('high', self::OWN + 10);
        $key = fn(array $body): FluteRequest => $this->as(['admin.roles'], ['roles:write'], $owner->id, $body);

        self::assertSame('forbidden', $this->code($this->patch('roles', $low, $key(['priority' => self::OWN + 20]))));
        self::assertSame('forbidden', $this->code($this->patch('roles', $low, $key(['priority' => self::OWN]))));
        self::assertSame(10, $this->rank($low), 'a refused move leaves the rank where it was');
        self::assertSame('forbidden', $this->code($this->patch('roles', $high, $key(['name' => $this->prefix . 'x']))));
        self::assertSame('forbidden', $this->code($this->patch('roles', $owner->roles[0], $key([
            'color' => '#000000',
        ]))));

        self::assertSame(200, $this->patch('roles', $low, $key([
            'name' => $this->prefix . 'renamed',
        ]))->getStatusCode());
        self::assertSame(200, $this->patch('roles', $low, $key(['priority' => 20]))->getStatusCode());
        self::assertSame(20, $this->rank($low));

        $ownerless = $this->patch('roles', $low, $this->as(['admin.roles'], ['roles:write'], null, [
            'color' => '#111111',
        ]));
        self::assertSame('forbidden', $this->code($ownerless), 'a key without an owner has no rank');

        $boss = $this->patch('roles', $high, $this->as(['admin.boss'], ['roles:write'], null, [
            'priority' => self::OWN + 30,
        ]));
        self::assertSame(200, $boss->getStatusCode(), (string) $boss->getContent());
        self::assertSame(self::OWN + 30, $this->rank($high));
    }

    public function test_a_key_without_a_living_owner_edits_no_role_even_below_zero(): void
    {
        $negative = $this->role('negative', -1);
        $gone = $this->user('gone', $this->role('gone_own', self::OWN));
        db()->update('users', ['deleted_at' => new \DateTimeImmutable()], ['id' => $gone->id])->run();
        $missing = 2_000_000_000;

        foreach ([null, $gone->id, $missing] as $ownerId) {
            $edit = $this->as(['admin.roles'], ['roles:write'], $ownerId, ['color' => '#111111']);
            self::assertSame('forbidden', $this->code($this->patch('roles', $negative, $edit)), (string) $ownerId);
            $move = $this->as(['admin.roles'], ['roles:write'], $ownerId, ['priority' => -2]);
            self::assertSame('forbidden', $this->code($this->patch('roles', $negative, $move)), (string) $ownerId);
        }

        self::assertSame(-1, $this->rank($negative));
    }

    public function test_a_key_edits_only_accounts_below_its_owner(): void
    {
        $owner = $this->user('owner', $this->role('own', self::OWN));
        $below = $this->user('below', $this->role('low', 10));
        $above = $this->user('above', $this->role('high', self::OWN + 10));
        $key = fn(array $body): FluteRequest => $this->as(['admin.users'], ['users:write'], $owner->id, $body);

        self::assertSame('forbidden', $this->code($this->patch('users', $above, $key(['hidden' => true]))));
        self::assertFalse(User::findByPK($above->id)->hidden);
        self::assertSame(200, $this->patch('users', $below, $key(['hidden' => true]))->getStatusCode());
        self::assertSame(200, $this->patch('users', $owner, $key(['hidden' => true]))->getStatusCode(), 'their own');

        $boss = $this->patch('users', $above, $this->as(['admin.boss'], ['users:write'], null, ['hidden' => true]));
        self::assertSame(200, $boss->getStatusCode(), (string) $boss->getContent());
    }

    private function role(string $name, int $rank): Role
    {
        $role = new Role();
        $role->name = $this->prefix . $name;
        $role->priority = $rank;
        $role->saveOrFail();

        return $role;
    }

    private function user(string $name, Role $role): User
    {
        $user = new User();
        $user->name = $this->prefix . $name;
        $user->email = $this->prefix . $name . '@example.test';
        $user->addRole($role);
        $user->saveOrFail();

        return $user;
    }

    private function rank(Role $role): int
    {
        return (int) db()->select('priority')->from('roles')->where('id', $role->id)->fetchAll()[0]['priority'];
    }

    private function patch(string $resource, Role|User $record, FluteRequest $request): JsonResponse
    {
        return ( new ResourceApiController() )->update($request, $resource, (string) $record->id);
    }

    /**
     * @param list<string> $permissions
     * @param list<string> $scopes
     * @param array<string, mixed> $body
     */
    private function as(array $permissions, array $scopes, ?int $ownerId, array $body): FluteRequest
    {
        $request = FluteRequest::create(
            '/api/v1',
            'PATCH',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: (string) json_encode($body),
        );
        $request->attributes->set(
            ApiActor::REQUEST_ATTRIBUTE,
            new ApiActor(1, $permissions, 'PHPUnit', $scopes, $ownerId),
        );

        return $request;
    }

    private function code(JsonResponse $response): ?string
    {
        return json_decode((string) $response->getContent(), true)['errors'][0]['code'] ?? null;
    }
}
