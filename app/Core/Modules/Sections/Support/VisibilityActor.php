<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Support;

use Flute\Core\Services\UserService;

final class VisibilityActor
{
    public const MOBILE = 'mobile';

    public const TABLET = 'tablet';

    public const DESKTOP = 'desktop';

    private const MOBILE_PATTERN = '/Mobile|Android.*Mobile|iPhone|iPod/i';

    private const TABLET_PATTERN = '/iPad|Android|Tablet/i';

    public function __construct(
        public readonly bool $loggedIn = false,
        public readonly array $roles = [],
        public readonly string $device = self::DESKTOP,
        public readonly ?\DateTimeImmutable $now = null,
        private readonly ?\Closure $granted = null,
    ) {
    }

    public static function current(): self
    {
        $users = app(UserService::class);

        return $users instanceof UserService ? self::of($users) : new self();
    }

    private static function of(UserService $users): self
    {
        $user = $users->getCurrentUser();

        $roles = [];
        if ($user !== null) {
            foreach ($user->roles as $role) {
                $roles[] = (int) $role->id;
            }
        }

        return new self(
            $users->isLoggedIn(),
            $roles,
            self::device((string) request()->headers->get('User-Agent', '')),
            null,
            static fn(string $permission): bool => $users->can($permission),
        );
    }

    public static function device(string $userAgent): string
    {
        if (preg_match(self::MOBILE_PATTERN, $userAgent) === 1) {
            return self::MOBILE;
        }

        return preg_match(self::TABLET_PATTERN, $userAgent) === 1 ? self::TABLET : self::DESKTOP;
    }

    public function can(string $permission): bool
    {
        return $this->granted !== null && ( $this->granted )($permission) === true;
    }

    public function at(): \DateTimeImmutable
    {
        return $this->now ?? new \DateTimeImmutable();
    }
}
