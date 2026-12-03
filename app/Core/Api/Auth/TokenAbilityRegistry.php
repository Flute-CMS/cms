<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Auth;

/**
 * Catalogue of personal-access-token abilities; modules add theirs from boot() via api()->ability().
 * The wildcard '*' is implicit and never registered here.
 */
final class TokenAbilityRegistry
{
    /** @var array<string, string> ability => human title */
    private array $abilities = [];

    /** @var array<string, true> abilities a token only gets when asked for by name */
    private array $explicit = [];

    /** @param bool $implicit false = never part of the default set a token gets when it asks for none */
    public function register(string $ability, string $title, bool $implicit = true): self
    {
        $ability = trim($ability);

        if ($ability !== '' && $ability !== '*') {
            $this->abilities[$ability] = $title;
            if ($implicit) {
                unset($this->explicit[$ability]);
            } else {
                $this->explicit[$ability] = true;
            }
        }

        return $this;
    }

    /** @return list<string> registered abilities that are handed out by default */
    public function implicit(): array
    {
        return array_values(array_diff(array_keys($this->abilities), array_keys($this->explicit)));
    }

    public function has(string $ability): bool
    {
        return isset($this->abilities[$ability]);
    }

    /** Human title of a registered ability, or null when unknown. */
    public function get(string $ability): ?string
    {
        return $this->abilities[$ability] ?? null;
    }

    /** @return list<string> */
    public function abilities(): array
    {
        return array_keys($this->abilities);
    }

    /** @return list<array{ability: string, title: string}> */
    public function all(): array
    {
        $out = [];
        foreach ($this->abilities as $ability => $title) {
            $out[] = ['ability' => $ability, 'title' => $title];
        }

        return $out;
    }
}
