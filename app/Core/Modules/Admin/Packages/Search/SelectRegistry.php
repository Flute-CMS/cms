<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search;

use Flute\Core\Database\Entities\Module;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;

class SelectRegistry
{
    /**
     * @var array<string, array>
     */
    private array $entities = [];

    public function __construct()
    {
        $this->entities = $this->getEntities();
    }

    public function register(string $alias, array $config): void
    {
        $this->entities[$alias] = $config;
    }

    public function has(string $alias): bool
    {
        return isset($this->entities[$alias]);
    }

    public function get(string $alias): ?array
    {
        return $this->entities[$alias] ?? null;
    }

    /** @return array<string, array> every registered alias, defaults included */
    public function all(): array
    {
        return $this->entities;
    }

    /** @deprecated use register() instead */
    public function registerEntity(string $alias, array $config): void
    {
        $this->register($alias, $config);
    }

    public function canUserAccessAlias(string $alias): bool
    {
        $config = $this->get($alias);
        if (!$config) {
            return false;
        }
        $perm = $config['permission'] ?? null;
        if (!$perm) {
            return false;
        }

        return user()->can($perm);
    }

    /** Built-in defaults seeded at construction; the live set is {@see all()}. */
    public function getEntities(): array
    {
        // Everyone the admin user list shows: rank is enforced by the action that changes a user or a role.
        $users = [
            'class' => User::class,
            'permission' => 'admin.users',
            'searchFields' => ['name', 'email', 'login'],
            // Starts-with: the account table is the big one, and each of these columns has an index.
            'prefix' => true,
            'displayField' => 'name',
            'valueField' => 'id',
            'limit' => 20,
            'extraFields' => ['avatar', 'email', 'login'],
            'optionView' => 'admin::partials.select.user-option',
            'itemView' => 'admin::partials.select.user-item',
            'lazy' => true,
        ];

        return [
            'servers' => [
                'class' => Server::class,
                'permission' => 'admin.servers',
                'searchFields' => ['name', 'ip', 'mod'],
                'displayField' => 'name',
                'valueField' => 'id',
                'limit' => 20,
                'extraFields' => ['ip', 'port', 'mod'],
                'optionView' => 'admin::partials.select.server-option',
                'itemView' => 'admin::partials.select.server-item',
                'lazy' => true,
            ],
            'users' => $users,
            // Whom this staff member may give a role: strictly below their rank (the action checks it again).
            'users-manageable' => $users
                + [
                    'scope' => static function ($select) {
                        if (!user()->can('admin.boss')) {
                            $select->where(
                                'id',
                                'NOT IN',
                                db()
                                    ->select('ur.user_id')
                                    ->from('user_roles AS ur')
                                    ->innerJoin('roles', 'r')
                                    ->on('r.id', 'ur.role_id')
                                    ->where('r.priority', '>=', user()->getHighestPriority()),
                            );
                        }
                    },
                ],
            'players' => [
                'class' => Player::class,
                'permission' => 'admin.users',
                'searchFields' => ['name'],
                'displayField' => 'name',
                'valueField' => 'id',
                'limit' => 20,
                'extraFields' => ['id'],
                'optionView' => 'admin::partials.select.player-option',
                'itemView' => 'admin::partials.select.player-item',
                'lazy' => true,
            ],
            'server-groups' => [
                'class' => \Flute\Core\Database\Entities\ServerGroup::class,
                'permission' => 'admin.servers',
                'searchFields' => ['name', 'slug'],
                'displayField' => 'name',
                'valueField' => 'id',
                'limit' => 20,
                'lazy' => true,
            ],
            'roles' => [
                'class' => Role::class,
                'permission' => 'admin.roles',
                'searchFields' => ['name'],
                'displayField' => 'name',
                'valueField' => 'id',
                'limit' => 20,
                'extraFields' => ['color', 'icon'],
                'optionView' => 'admin::partials.select.role-option',
                'itemView' => 'admin::partials.select.role-item',
                'scope' => static function ($select) {
                    if (!user()->can('admin.boss')) {
                        $myPriority = user()->getHighestPriority();
                        $select->where('priority', '<', $myPriority);
                    }
                },
            ],
            'permissions' => [
                'class' => Permission::class,
                'permission' => 'admin.permissions',
                'searchFields' => ['name'],
                'displayField' => 'name',
                'valueField' => 'id',
                'limit' => 100,
                'optionView' => 'admin::partials.select.permission-option',
                'itemView' => 'admin::partials.select.permission-item',
            ],
            'gateways' => [
                'class' => PaymentGateway::class,
                'permission' => 'admin.gateways',
                'searchFields' => ['name', 'adapter'],
                'displayField' => 'name',
                'valueField' => 'id',
                'limit' => 20,
                'extraFields' => ['adapter'],
                'optionView' => 'admin::partials.select.gateway-option',
                'itemView' => 'admin::partials.select.gateway-item',
                'lazy' => true,
            ],
            'modules' => [
                'class' => Module::class,
                'permission' => 'admin.modules',
                'searchFields' => ['name'],
                'displayField' => 'name',
                'valueField' => 'id',
                'limit' => 20,
            ],
            'socials' => [
                'class' => SocialNetwork::class,
                'permission' => 'admin.socials',
                'searchFields' => ['key'],
                'displayField' => 'key',
                'valueField' => 'id',
                'limit' => 20,
                'optionView' => 'admin::partials.select.social-option',
                'itemView' => 'admin::partials.select.social-item',
            ],
        ];
    }
}
