<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

use Psr\Container\ContainerInterface;

/**
 * Maps entity classes to policy classes for per-record authorization.
 *
 * Resolution walks the record class and its parents, so ORM proxies and subclasses match.
 */
class PolicyRegistry
{
    /** @var array<string, string> */
    protected array $policies = [];

    /**
     * Resolved policy instances cached by record class (null = no policy).
     *
     * @var array<class-string, object|null>
     */
    protected array $resolved = [];

    public function __construct(
        protected ?ContainerInterface $container = null,
    ) {
    }

    public function register(string $entityClass, string $policyClass): void
    {
        $this->policies[ltrim($entityClass, '\\')] = ltrim($policyClass, '\\');
        $this->resolved = [];
    }

    public function has(string $entityClass): bool
    {
        return isset($this->policies[ltrim($entityClass, '\\')]);
    }

    /**
     * Policy class mapped to exactly this entity class (no parent walk — use
     * policyFor() to resolve for a live record).
     */
    public function get(string $entityClass): ?string
    {
        return $this->policies[ltrim($entityClass, '\\')] ?? null;
    }

    /** @return array<string, string> entity class => policy class */
    public function all(): array
    {
        return $this->policies;
    }

    public function policyFor(object $record): ?object
    {
        $recordClass = $record::class;

        if (array_key_exists($recordClass, $this->resolved)) {
            return $this->resolved[$recordClass];
        }

        $policyClass = $this->resolvePolicyClass($recordClass);

        return $this->resolved[$recordClass] = $policyClass === null ? null : $this->makePolicy($policyClass);
    }

    /**
     * Maps an ability string to a policy method name ("users.edit" -> "edit",
     * "users.assign-roles" -> "assignRoles").
     */
    public static function abilityMethod(string $ability): string
    {
        $dotPosition = strrpos($ability, '.');
        $segment = $dotPosition === false ? $ability : substr($ability, $dotPosition + 1);

        return lcfirst(str_replace(['-', '_', ' '], '', ucwords($segment, '-_ ')));
    }

    /**
     * @param class-string $recordClass
     */
    protected function resolvePolicyClass(string $recordClass): ?string
    {
        $candidates = [$recordClass, ...array_values(class_parents($recordClass) ?: [])];

        foreach ($candidates as $candidate) {
            if (isset($this->policies[$candidate])) {
                return $this->policies[$candidate];
            }
        }

        return null;
    }

    protected function makePolicy(string $policyClass): object
    {
        if ($this->container !== null && $this->container->has($policyClass)) {
            return $this->container->get($policyClass);
        }

        return new $policyClass();
    }
}
