<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Moderation;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Restrictions\RestrictionForm;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Wire\WireRegistry;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Response;

/** Accounts, requests and query counting shared by the moderation layer's integration tests. */
trait ModerationHarness
{
    /** @var list<object> */
    private array $created = [];

    private function account(int $priority, string ...$permissions): User
    {
        $role = new Role();
        $role->name = 'phpunit_mod_' . bin2hex(random_bytes(3));
        $role->priority = $priority;
        $role->save();
        $this->created[] = $role;
        foreach ($permissions as $name) {
            $permission = Permission::query()->where(['name' => $name])->fetchOne();
            if (!$permission instanceof Permission) {
                $permission = new Permission();
                $permission->name = $name;
                $permission->desc = $name;
                $permission->save();
                $this->created[] = $permission;
            }
            $role->addPermission($permission);
        }
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Mod ' . bin2hex(random_bytes(3));
        $user->email = 'phpunit_mod_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->save();
        $this->created[] = $user;
        $user->addRole($role);
        $user->save();

        return $user;
    }

    private function actAs(?User $user): void
    {
        user()->clearCurrentUser();
        if ($user !== null) {
            user()->setCurrentUser($user);
        }
    }

    private function open(App $app, string $path): Response
    {
        $request = FluteRequest::create($path, 'GET');
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    /** @param array<string, scalar> $input */
    private function send(App $app, string $path, array $input): Response
    {
        $request = FluteRequest::create(
            $path,
            'POST',
            $input
            + [
                '_csrf_token' => $app->get(CsrfTokenService::class)->getToken(),
            ],
        );
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }

    /**
     * @param array<string, scalar> $input
     */
    private function wire(App $app, string $surface, string $action, array $input): ?ActionResult
    {
        $app->bind(FluteRequest::class, FluteRequest::create('/wire', 'POST', $input));
        $descriptor = $app
            ->get(WireRegistry::class)
            ->get($surface)
            ?->actions(PageContext::permissive($input))
            ->get($action);

        return $descriptor?->run(PageContext::permissive($input), static fn(string $class) => $app->get($class));
    }

    /**
     * Form input for a typed reason, or for the registered reason with this label.
     *
     * @return array<string, string>
     */
    private function restrictionInput(
        App $app,
        string $scope,
        string $term,
        string $reason,
        ?string $preset = null,
    ): array {
        $input = ['term' => $term];
        foreach ($app->get(RestrictionForm::class)->fields($scope) as $field) {
            if ($field->name === 'scope') {
                $input['scope'] = $scope;
            }
            if ($field->name === 'preset') {
                $input['preset'] = $preset === null ? 'other' : (string) array_search($preset, $field->options, true);
            }
        }

        return $preset === null ? $input + ['reason' => $reason] : $input;
    }

    /** @return list<string> */
    private function queriesOf(callable $run): array
    {
        $log = new class extends AbstractLogger {
            /** @var list<string> */
            public array $queries = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->queries[] = (string) $message;
            }
        };
        $driver = dbal()->database('default')->getDriver();
        self::assertInstanceOf(LoggerAwareInterface::class, $driver);
        $driver->setLogger($log);

        try {
            $run();
        } finally {
            $driver->setLogger(new NullLogger());
        }

        return $log->queries;
    }

    /** Rows are removed for good: an account deleted through the ORM is only marked deleted. */
    private function dropCreated(): void
    {
        user()->clearCurrentUser();
        $of = fn(string $class): array => array_values(array_filter(array_map(static fn(object $row): ?int => $row
            instanceof $class
            && isset($row->id)
                ? $row->id
                : null, $this->created)));
        $in = static fn(array $ids): Parameter => new Parameter($ids === [] ? [0] : $ids);
        $users = $of(User::class);
        $roles = $of(Role::class);

        db()->delete('user_write_restrictions')->where('user_id', 'IN', $in($users))->run();
        db()->delete('user_write_restrictions')->where('created_by', 'IN', $in($users))->run();
        db()->delete('content_reports')->where('reporter_id', 'IN', $in($users))->run();
        db()->delete('notifications')->where('user_id', 'IN', $in($users))->run();
        // A test that owns audit_logs has its own rows removed by mark: the site's rows of these entities stay.
        if (!method_exists(static::class, 'ownedTables') || !in_array('audit_logs', static::ownedTables(), true)) {
            db()
                ->delete('audit_logs')
                ->where('entity', 'IN', new Parameter(['write_restriction', 'content_report', 'inbox']))
                ->run();
        }
        db()->delete('user_roles')->where('user_id', 'IN', $in($users))->run();
        db()->delete('role_permissions')->where('role_id', 'IN', $in($roles))->run();
        db()->delete('users')->where('id', 'IN', $in($users))->run();
        db()->delete('roles')->where('id', 'IN', $in($roles))->run();
        db()
            ->delete('permissions')
            ->where('id', 'IN', $in($of(Permission::class)))
            ->run();
        db()
            ->delete('players')
            ->where('id', 'IN', $in($of(Player::class)))
            ->run();
        $this->created = [];
    }
}
