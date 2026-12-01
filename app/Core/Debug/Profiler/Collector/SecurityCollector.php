<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\Services\UserService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security panel: the authenticated user, granted roles and permissions; the raw auth token is never exposed.
 * Fail-safe: any failure degrades to the guest baseline.
 */
final class SecurityCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        // Guest baseline — kept if no user resolves or anything below throws.
        $this->setData($this->guestBaseline());

        try {
            $svc = function_exists('app') ? app(UserService::class) : null;
            if (!$svc instanceof UserService) {
                return;
            }

            $user = $svc->getCurrentUser();
            if (!$user instanceof User) {
                return;
            }

            $roles = $this->roles($user);
            $perms = $this->permissions($user);

            $this->setData([
                'authenticated' => true,
                'user_id' => (int) $user->id,
                'name' => (string) $user->name,
                'login' => (string) ( $user->login ?? '' ),
                'email' => $this->maskEmail((string) ( $user->email ?? '' )),
                'roles' => $roles,
                'primary_role' => $roles[0]['name'] ?? '',
                'permissions' => $perms,
                'permission_count' => count($perms),
                'highest_priority' => $this->highestPriority($svc, $user),
                'guard' => 'session',
                'authenticator' => 'Session (cookie)',
                'user_class' => $user::class,
                'token_present' => $this->sessionHasToken(),
                'session_user_id' => $this->sessionUserId(),
            ]);
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a profiler collector must never throw into the kernel.
        }
    }

    public function getName(): string
    {
        return 'security';
    }

    public function getToolbarSegment(): ?string
    {
        if (!$this->get('authenticated')) {
            return 'guest';
        }

        $name = (string) $this->get('name');

        return $name !== '' ? $name : '#' . $this->getInt('user_id');
    }

    /** Green when a user is authenticated, neutral for guests. */
    public function getStatus(): string
    {
        return $this->get('authenticated') ? 'success' : 'normal';
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<path d="M12 3a12 12 0 0 0 8.5 3a12 12 0 0 1 -8.5 15a12 12 0 0 1 -8.5 -15a12 12 0 0 0 8.5 -3"></path>'
            . '<path d="M12 11m-1 0a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"></path>'
            . '<path d="M12 12l0 2.5"></path></svg>'
        );
    }

    /** @return array<string,mixed> */
    private function guestBaseline(): array
    {
        return [
            'authenticated' => false,
            'user_id' => null,
            'name' => '',
            'login' => '',
            'email' => '',
            'roles' => [],
            'primary_role' => '',
            'permissions' => [],
            'permission_count' => 0,
            'highest_priority' => 0,
            'guard' => 'session',
            'authenticator' => 'Session (cookie)',
            'user_class' => '',
            'token_present' => $this->sessionHasToken(),
            'session_user_id' => $this->sessionUserId(),
        ];
    }

    /** @return array<int,array{name:string,priority:int,color:string,primary:bool}> */
    private function roles(User $user): array
    {
        $roles = [];
        foreach ($user->getSortedRoles() as $i => $role) {
            if (!$role instanceof Role) {
                continue;
            }
            $roles[] = [
                'name' => (string) $role->name,
                'priority' => $role->priority,
                'color' => (string) ( $role->color ?? '' ),
                'primary' => $i === 0,
            ];
        }

        return $roles;
    }

    /** @return array<string,string> permission name => description */
    private function permissions(User $user): array
    {
        $perms = [];
        foreach ($user->getPermissions() as $perm) {
            if (!$perm instanceof Permission) {
                continue;
            }
            $perms[(string) $perm->name] = (string) ( $perm->desc ?? '' );
        }
        ksort($perms);

        return $perms;
    }

    private function highestPriority(UserService $svc, User $user): int
    {
        try {
            return (int) $svc->getHighestPriority($user);
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Reads without starting a session: opening one would hand every anonymous visitor a session cookie in debug only,
     * which the profiler is meant to observe, not cause.
     */
    private function readSession(string $key): mixed
    {
        if (!function_exists('session')) {
            return null;
        }

        $session = session();
        $name = $session->getName();

        if (!$session->isStarted() && ( $name === '' || !isset($_COOKIE[$name]) )) {
            return null;
        }

        return $session->get($key);
    }

    private function sessionHasToken(): bool
    {
        try {
            return !empty($this->readSession('auth_token'));
        } catch (\Throwable) {
            return false;
        }
    }

    private function sessionUserId(): ?int
    {
        try {
            $id = $this->readSession('user_id');

            return $id === null ? null : (int) $id;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Reduce PII in the profiler: keep the first char + the domain. */
    private function maskEmail(string $email): string
    {
        if ($email === '' || !str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);
        $head = mb_substr($local, 0, 1);

        return $head . str_repeat('•', max(1, mb_strlen($local) - 1)) . '@' . $domain;
    }
}
