<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

use Flute\Core\Authorization\Contracts\AudienceSource;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Support\RequestMemo;
use Throwable;

/**
 * An account gets the best level of the groups it is in.
 * Keys: `all`, `role:<id>`, `<prefix>:<id>` of a registered {@see AudienceSource}.
 */
final class Audiences
{
    public const ALL = 'all';

    /** @var array<string, AudienceSource> */
    private array $sources = [];

    public function add(AudienceSource $source): void
    {
        $this->sources[$source->prefix()] = $source;
    }

    /** @return array<string, string> key => label: everyone, roles by priority, then each source's groups */
    public function groups(): array
    {
        return RequestMemo::remember('audiences.groups', 0, fn(): array => $this->readGroups());
    }

    /** @return array<string, string> */
    private function readGroups(): array
    {
        $out = [self::ALL => (string) __('def.everyone')];
        foreach (Role::query()->orderBy('priority', 'DESC')->fetchAll() as $role) {
            $out['role:' . $role->id] = (string) $role->name;
        }
        foreach ($this->sources as $prefix => $source) {
            foreach ($this->safely(static fn(): array => $source->groups()) as $id => $label) {
                $label = (string) $label;
                $out[$prefix . ':' . $id] = in_array($label, $out, true) ? $label . ' · ' . $source->label() : $label;
            }
        }

        return $out;
    }

    /** @return list<string> the groups this account is in, read once per request */
    public function of(User $user): array
    {
        return RequestMemo::remember('audiences', $user->id, function () use ($user): array {
            $out = [self::ALL];
            foreach ($user->roles as $role) {
                $out[] = 'role:' . $role->id;
            }
            foreach ($this->sources as $prefix => $source) {
                foreach ($this->safely(static fn(): array => $source->of($user)) as $id) {
                    $out[] = $prefix . ':' . $id;
                }
            }

            return array_values(array_unique($out));
        });
    }

    public static function isKey(mixed $key): bool
    {
        return is_string($key) && preg_match('/^(all|[a-z]+:[\w.-]{1,64})$/', $key) === 1;
    }

    /**
     * The best level of the account's groups. A group without a level gives `$missing`, "everyone" gives `$everyone`.
     *
     * @param array<string, int> $levels group key => level
     */
    public function level(User $user, array $levels, int $everyone = 0, int $missing = 0): int
    {
        return self::best($levels, $this->of($user), $everyone, $missing);
    }

    /**
     * @param array<string, int> $levels
     * @param list<string> $groups
     */
    public static function best(array $levels, array $groups, int $everyone = 0, int $missing = 0): int
    {
        $best = $levels[self::ALL] ?? $everyone;
        foreach ($groups as $group) {
            $best = max($best, $levels[$group] ?? ( $group === self::ALL ? $everyone : $missing ));
        }

        return $best;
    }

    /**
     * Groups the account is not in that would raise its level, lowest level first: what to offer
     * ("available with VIP").
     *
     * @param array<string, int> $levels
     * @return list<array{level: int, key: string, label: string}>
     */
    public function offers(User $user, array $levels): array
    {
        $mine = $this->of($user);
        $have = self::best($levels, $mine);
        $labels = $this->groups();
        $out = [];
        foreach ($levels as $group => $level) {
            if ($level > $have && !in_array($group, $mine, true) && isset($labels[$group])) {
                $out[] = ['level' => $level, 'key' => $group, 'label' => $labels[$group]];
            }
        }
        usort($out, static fn(array $a, array $b): int => $a['level'] <=> $b['level']);

        return $out;
    }

    /** A source that fails (its module half-removed, its tables gone) adds nothing instead of breaking the page. */
    private function safely(callable $read): array
    {
        try {
            return (array) $read();
        } catch (Throwable $e) {
            logs()->warning('audiences.source_failed', ['error' => $e->getMessage()]);

            return [];
        }
    }
}
