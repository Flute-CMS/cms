<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\HasMany;
use Cycle\Annotated\Annotation\Relation\ManyToMany;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

#[Entity(repository: "Flute\Core\Database\Repositories\UserRepository")]
#[Table(indexes: [
    new Index(columns: ['name']),
    new Index(columns: ['login'], unique: true),
    new Index(columns: ['uri'], unique: true),
    new Index(columns: ['email'], unique: true),
    new Index(columns: ['last_logged', 'hidden']),
    new Index(columns: ['hidden']),
    new Index(columns: ['created_at']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
#[Behavior\SoftDelete(field: 'deletedAt', column: 'deleted_at')]
#[Behavior\Hook(callable: [
    \Flute\Core\Modules\Auth\Services\AuthenticationService::class,
    'forgetResetLinksOnEmailChange',
], events: [Behavior\Event\Mapper\Command\OnUpdate::class])]
class User extends ActiveRecord
{
    use \Flute\Core\Database\Scope\SoftDeletes;
    use \Flute\Core\Database\Concerns\HandlesUserCosmetics;
    use \Flute\Core\Database\Concerns\HandlesUserPresentation;

    // Digits are another player's id and the two names are routes, both win over the address.
    public const URI_PATTERN = '/^(?!(?:settings|editor)$)(?=.*[a-zA-Z])[a-zA-Z0-9._-]+$/D';

    protected const IS_ONLINE_TIME = 600;

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', nullable: true)]
    public ?string $login = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $uri = null;

    #[Column(type: 'string')]
    public string $name;

    #[Column(type: 'string', nullable: true)]
    public ?string $avatar = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $banner = null;

    /** Equipped decorative avatar frame; resolved to a URL by {@see getAvatarFrame()}. */
    #[Column(type: 'integer', nullable: true)]
    public ?int $avatarFrameId = null;

    /** Equipped profile effect (full-card animation); resolved by {@see getProfileEffectUrl()}. */
    #[Column(type: 'integer', nullable: true)]
    public ?int $profileEffectId = null;

    /** Equipped profile-card frame (an avatar_frames row of kind `profile`); resolved by {@see getProfileFrame()}. */
    #[Column(type: 'integer', nullable: true)]
    public ?int $profileFrameId = null;

    /** Equipped nickname style; resolved to CSS classes by {@see getNicknameStyleClass()}. */
    #[Column(type: 'integer', nullable: true)]
    public ?int $nicknameStyleId = null;

    /** Custom profile accent color (hex); adjusted per theme by {@see getProfileColorVariants()}. Null = fall back to role color. */
    #[Column(type: 'string', nullable: true)]
    public ?string $profileColor = null;

    /** Second profile color (hex) for the Discord-style card gradient; null = derived from {@see $profileColor}. */
    #[Column(type: 'string', nullable: true)]
    public ?string $profileColorSecondary = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $email = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $pendingEmail = null;

    /** Language of e-mails and notifications; null = the site default. */
    #[Column(type: 'string(8)', nullable: true)]
    public ?string $locale = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $password = null;

    #[Column(type: 'boolean', default: false)]
    public bool $verified = false;

    #[Column(type: 'boolean', default: false)]
    public bool $approved = false;

    #[Column(type: 'boolean', default: false)]
    public bool $hidden = false;

    #[Column(type: 'boolean', default: false)]
    public bool $isTemporary = false;

    #[Column(type: 'decimal(10,2)')]
    public float $balance = 0;

    /** @var list<UserSocialNetwork> */
    #[HasMany(target: 'UserSocialNetwork', cascade: true)]
    public array $socialNetworks = [];

    /** @var list<Role> */
    #[ManyToMany(target: 'Role', through: 'UserRole', cascade: true)]
    public array $roles = [];

    /** @var list<RememberToken> */
    #[HasMany(target: 'RememberToken', cascade: true)]
    public array $rememberTokens = [];

    /** @var list<UserDevice> */
    #[HasMany(target: 'UserDevice', cascade: true)]
    public array $userDevices = [];

    /** @var list<UserBlock> */
    #[HasMany(target: 'UserBlock', innerKey: 'id', outerKey: 'blockedBy_id', cascade: true)]
    public array $blocksGiven = [];

    /** @var list<UserBlock> */
    #[HasMany(target: 'UserBlock', innerKey: 'id', outerKey: 'user_id', cascade: true)]
    public array $blocksReceived = [];

    /** @var list<UserActionLog> */
    #[HasMany(target: 'UserActionLog', innerKey: 'id', outerKey: 'user_id', cascade: true)]
    public array $actionLogs = [];

    /** @var list<PaymentInvoice> */
    #[HasMany(target: 'PaymentInvoice', cascade: true)]
    public array $invoices = [];

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $last_logged = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $password_updated_at = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $deletedAt = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $two_factor_secret = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $two_factor_recovery_codes = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $two_factor_confirmed_at = null;

    /** Moved only by {@see \Flute\Core\Modules\Auth\Services\AccessVersion}: an assignment saved later turns the counter back. */
    #[Column(type: 'integer', default: 0)]
    public int $accessVersion = 0;

    #[Column(type: 'datetime', nullable: true, name: 'studio_seen_at')]
    public ?\DateTimeImmutable $studioSeenAt = null;

    /** @var array<array-key, mixed>|null Admin onboarding seen-state: key => unix time ({@see \Flute\Admin\UI\Onboarding\OnboardingState}). */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $onboarding = null;

    /** @var array<string,true>|null Lazy-built index for O(1) hasRole() lookups */
    private ?array $rolesIndex = null;

    /** @var array<string,true>|null Lazy-built index for O(1) hasPermission() lookups */
    private ?array $permissionsIndex = null;

    public function __construct()
    {
        $this->last_logged = new \DateTimeImmutable();
    }

    public function addRole(Role $role): void
    {
        if (!in_array($role, $this->roles, true)) {
            $this->roles[] = $role;
            $this->rolesIndex = null;
            $this->permissionsIndex = null;
        }
        \Flute\Core\Support\UserData::changed($this->id ?? 0);
    }

    public function removeRole(Role $role): void
    {
        $this->roles = array_values(array_filter($this->roles, static fn($r) => $r !== $role));
        $this->rolesIndex = null;
        $this->permissionsIndex = null;
        \Flute\Core\Support\UserData::changed($this->id ?? 0);
    }

    public function clearRoles(): void
    {
        $this->roles = [];
        $this->rolesIndex = null;
        $this->permissionsIndex = null;
        \Flute\Core\Support\UserData::changed($this->id ?? 0);
    }

    public function hasRole(string $roleName): bool
    {
        if ($this->rolesIndex === null) {
            $this->rolesIndex = [];
            foreach ($this->roles as $role) {
                $this->rolesIndex[$role->name] = true;
            }
        }

        return isset($this->rolesIndex[$roleName]);
    }

    public function setPassword(#[\SensitiveParameter] string $password): void
    {
        $this->password = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $this->password_updated_at = new \DateTimeImmutable();
    }

    public function hasPermission(string $permissionName): bool
    {
        if ($this->permissionsIndex === null) {
            $this->permissionsIndex = [];
            foreach ($this->roles as $role) {
                foreach ($role->permissions as $permission) {
                    if (!$permission instanceof Permission) {
                        continue;
                    }

                    $this->permissionsIndex[$permission->name] = true;
                }
            }
        }

        return isset($this->permissionsIndex[$permissionName]);
    }

    /** @return list<Permission> */
    public function getPermissions(): array
    {
        $permissions = [];

        foreach ($this->roles as $role) {
            foreach ($role->permissions as $permission) {
                if (!$permission instanceof Permission) {
                    continue;
                }

                $permissions[$permission->id] = $permission;
            }
        }

        return array_values($permissions);
    }

    public function getSocialNetwork(string $socialNetworkName): ?UserSocialNetwork
    {
        foreach ($this->socialNetworks as $socialNetwork) {
            if ($socialNetwork->socialNetwork?->key === $socialNetworkName) {
                return $socialNetwork;
            }
        }

        return null;
    }

    public function hasSocialNetwork(string $socialNetworkName): bool
    {
        foreach ($this->socialNetworks as $socialNetwork) {
            if ($socialNetwork->socialNetwork?->key === $socialNetworkName) {
                return true;
            }
        }

        return false;
    }

    public function removeSocialNetwork(string $socialNetworkName): void
    {
        $this->socialNetworks = array_values(array_filter(
            $this->socialNetworks,
            static fn($socialNetwork) => $socialNetwork->socialNetwork?->key !== $socialNetworkName,
        ));
    }

    public function addSocialNetwork(UserSocialNetwork $socialNetwork): void
    {
        $this->socialNetworks[] = $socialNetwork;
    }

    /**
     * Roles ordered by display priority, highest first.
     *
     * @return Role[]
     */
    public function getSortedRoles(): array
    {
        $roles = array_values(array_filter($this->roles, static fn($role) => $role instanceof Role));

        usort($roles, static function (Role $a, Role $b): int {
            $priorityCompare = $b->priority <=> $a->priority;

            if ($priorityCompare !== 0) {
                return $priorityCompare;
            }

            return ( $a->id ?? 0 ) <=> ( $b->id ?? 0 );
        });

        return $roles;
    }

    public function getPrimaryRole(): ?Role
    {
        return $this->getSortedRoles()[0] ?? null;
    }

    public function isBlocked(): bool
    {
        $now = new \DateTimeImmutable();
        foreach ($this->blocksReceived as $block) {
            $blockedUntil = $block->blockedUntil;

            if ($blockedUntil === null || $blockedUntil > $now) {
                if ($block->isActive) {
                    return true;
                }
            }
        }

        return false;
    }

    public function getBlockInfo(): ?array
    {
        $now = new \DateTimeImmutable();
        foreach ($this->blocksReceived as $block) {
            if (!$block->isActive) {
                continue;
            }

            $blockedUntil = $block->blockedUntil;

            if ($blockedUntil === null || $blockedUntil > $now) {
                return [
                    'reason' => $block->reason,
                    'blockedBy' => $block->blockedBy,
                    'blockedFrom' => $block->blockedFrom,
                    'blockedUntil' => $block->blockedUntil,
                ];
            }
        }

        return null;
    }

    public function isTemporary(): bool
    {
        return $this->isTemporary;
    }

    public function getMainRole(): ?string
    {
        return $this->getPrimaryRole()?->name;
    }

    /** A confirmed second factor stays required even when its secret is lost: the login then fails, never skips it. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }
}
