<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities;

use Flute\Core\Ai\Capabilities\Attributes\Capability;
use Flute\Core\Ai\Capabilities\Attributes\Method;
use Flute\Core\Ai\Capabilities\Exceptions\CapabilityDenied;
use Flute\Core\Ai\Tools\ToolRegistry;
use ReflectionClass;
use ReflectionMethod;

/**
 * Domain APIs registered by the core and modules, callable by name; {@see call()} is the only door,
 * since authorization is enforced there per call. Modes: `readonly` refuses writes, `preview` records them.
 */
final class CapabilityRegistry
{
    /** @var array<string, CapabilityDescriptor|class-string> a class name until first use */
    private array $capabilities = [];

    /** @var array<class-string, true> registered by name, not loaded yet: loading every one costs each request megabytes */
    private array $pending = [];

    /** @var array<class-string, true> */
    private array $admitted = [];

    /** @var array<string, \Closure(Change): ?string> */
    private array $reverts = [];

    private ?ChangeJournalInterface $journal = null;

    private string $run = '';

    /** @var list<array{capability: string, method: string, args: array<int|string, mixed>}> */
    private array $intents = [];

    /**
     * Attaches the run journal. A dry-run passes the in-memory one; apply passes the durable one
     * so the run can be undone.
     */
    public function journal(?ChangeJournalInterface $journal, string $run = ''): void
    {
        $this->journal = $journal;
        $this->run = $run;
        $this->intents = [];
    }

    /** Id of the run this registry is attached to, '' outside a run. */
    public function run(): string
    {
        return $this->run;
    }

    /** Whether a journal is attached, i.e. a write made now can be undone. */
    public function journaling(): bool
    {
        return $this->journal !== null && $this->run !== '';
    }

    /**
     * Records a change made outside a capability method (a hand-written tool), so `undo` covers it.
     * @throws \RuntimeException when no journal is attached (the write must not happen)
     */
    public function record(string $capability, string $method, Change $change): void
    {
        if (!$this->journaling()) {
            throw new \RuntimeException(
                'No change journal is attached to this run, so the change could not be made undoable.',
            );
        }

        $this->journal->record($this->run, $capability, $method, $change);
    }

    /**
     * Writes a `preview` pass declined to perform, in call order: the plan a human approves.
     * @return list<array{capability: string, method: string, args: array<int|string, mixed>}>
     */
    public function intents(): array
    {
        return $this->intents;
    }

    /**
     * Registers a capability. A class name is loaded when the registry is first read, so a provider may register from boot(), which also runs for queue workers and cron.
     * A named class without the attribute or with a taken id is logged and skipped at that read.
     *
     * @param object|class-string $capability
     *
     * @throws \InvalidArgumentException when the object carries no attribute or its id is taken
     */
    public function register(object|string $capability): void
    {
        if (is_string($capability)) {
            $class = ltrim($capability, '\\');
            if (!isset($this->admitted[$class])) {
                $this->pending[$class] = true;
            }

            return;
        }

        $this->admitPending();
        $this->admit($capability);
    }

    private function admitPending(): void
    {
        while ($this->pending !== []) {
            $class = array_key_first($this->pending);
            unset($this->pending[$class]);

            try {
                $this->admit($class);
            } catch (\Throwable $e) {
                logs()->error("Capability {$class} was skipped: " . $e->getMessage());
            }
        }
    }

    /** @param object|class-string $capability */
    private function admit(object|string $capability): void
    {
        $reflection = new ReflectionClass($capability);
        $attribute = $reflection->getAttributes(Capability::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;

        if ($attribute === null) {
            throw new \InvalidArgumentException($reflection->getName() . ' is not marked with #[Capability].');
        }

        /** @var Capability $meta */
        $meta = $attribute->newInstance();

        if (isset($this->capabilities[$meta->id])) {
            throw new \InvalidArgumentException("Capability '{$meta->id}' is already registered.");
        }

        $this->admitted[$reflection->getName()] = true;
        $this->capabilities[$meta->id] = is_string($capability)
            ? $reflection->getName()
            : new CapabilityDescriptor($meta, $capability, $this->resolveMethods($reflection));
    }

    /** @return array<string, CapabilityDescriptor> */
    public function all(): array
    {
        $this->admitPending();
        $all = [];

        foreach (array_keys($this->capabilities) as $id) {
            $all[$id] = $this->get($id);
        }

        return array_filter($all);
    }

    public function has(string $id): bool
    {
        $this->admitPending();

        return isset($this->capabilities[$id]);
    }

    public function get(string $id): ?CapabilityDescriptor
    {
        $this->admitPending();
        $entry = $this->capabilities[$id] ?? null;

        if (!is_string($entry)) {
            return $entry;
        }

        $reflection = new ReflectionClass($entry);
        /** @var Capability $meta */
        $meta = $reflection->getAttributes(Capability::class, \ReflectionAttribute::IS_INSTANCEOF)[0]->newInstance();

        return $this->capabilities[$id] = new CapabilityDescriptor(
            $meta,
            $reflection->newInstance(),
            $this->resolveMethods($reflection),
        );
    }

    /**
     * Undo for a module's own '@…' change kind. Entity classes and Change::FILE need none: the journal restores them.
     * @param \Closure(Change): ?string $revert
     */
    public function reverts(string $entity, \Closure $revert): void
    {
        if (isset($this->reverts[$entity])) {
            throw new \InvalidArgumentException("An undo for '{$entity}' is already registered.");
        }

        $this->reverts[$entity] = $revert;
    }

    /** @return (\Closure(Change): ?string)|null */
    public function reverter(string $entity): ?\Closure
    {
        return $this->reverts[$entity] ?? null;
    }

    /**
     * Capabilities visible to this caller, with at least one callable method.
     *
     * @param  callable(string): bool  $can
     * @param  list<string>|null       $scope null = the whole registry
     * @return list<CapabilityDescriptor>
     */
    public function available(string $mode, callable $can, ?array $scope = null): array
    {
        $visible = [];

        foreach ($this->all() as $descriptor) {
            if ($scope !== null && !in_array($descriptor->id(), $scope, true)) {
                continue;
            }

            if ($descriptor->methodsFor($mode, $can) !== []) {
                $visible[] = $descriptor;
            }
        }

        return $visible;
    }

    /**
     * One line per capability — the cheap index the model carries at all times.
     *
     * @param callable(string): bool $can
     * @param list<string>|null      $scope
     */
    public function outline(string $mode, callable $can, ?array $scope = null): string
    {
        $lines = [];

        foreach ($this->available($mode, $can, $scope) as $descriptor) {
            $methods = array_map(
                static fn(CapabilityMethod $method): string => $method->name,
                $descriptor->methodsFor($mode, $can),
            );

            $lines[] =
                '- '
                . $descriptor->id()
                . ( $descriptor->meta->summary !== '' ? ' — ' . $descriptor->meta->summary : '' )
                . ' ['
                . implode(', ', $methods)
                . ']';
        }

        return implode("\n", $lines);
    }

    /**
     * Full signatures of one capability. Methods the user may not call are absent, not merely marked.
     *
     * @param callable(string): bool $can
     * @param list<string>|null      $scope
     */
    public function describe(string $id, string $mode, callable $can, ?array $scope = null): string
    {
        $descriptor = $this->get($id);

        if ($descriptor === null || $scope !== null && !in_array($id, $scope, true)) {
            return '';
        }

        $lines = [$descriptor->id() . ' — ' . $descriptor->meta->summary];

        foreach ($descriptor->methodsFor($mode, $can) as $method) {
            $lines[] =
                '  '
                . $method->signature()
                . ( $method->mutates() ? '  [write]' : '' )
                . ( $method->meta->summary !== '' ? "\n      " . $method->meta->summary : '' );
        }

        return implode("\n", $lines);
    }

    /**
     * Rank capabilities against a plain-word query. Deliberately dumb: an exact
     * id hit outranks a word found anywhere in the capability's text.
     *
     * @param  callable(string): bool  $can
     * @param  list<string>|null       $scope
     * @return list<CapabilityDescriptor>
     */
    public function search(string $query, string $mode, callable $can, ?array $scope = null, int $limit = 10): array
    {
        $words = array_filter(preg_split('/[^\p{L}\p{N}_]+/u', mb_strtolower(trim($query))) ?: []);

        if ($words === []) {
            return array_slice($this->available($mode, $can, $scope), 0, $limit);
        }

        $scored = [];

        foreach ($this->available($mode, $can, $scope) as $descriptor) {
            $haystack = $descriptor->haystack();
            $score = 0;

            foreach ($words as $word) {
                if ($descriptor->id() === $word) {
                    $score += 10;
                } elseif (str_contains($haystack, $word)) {
                    $score += 1;
                }
            }

            if ($score > 0) {
                $scored[] = ['score' => $score, 'descriptor' => $descriptor];
            }
        }

        usort($scored, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice(array_column($scored, 'descriptor'), 0, $limit);
    }

    /**
     * @param  array<int|string, mixed>  $args  positional list or named map
     * @param  callable(string): bool    $can
     * @param  list<string>|null         $scope
     *
     * @throws CapabilityDenied when scope, mode or permission forbids the call
     * @throws \Exception whatever the method itself refuses with (usually InvalidArgumentException)
     */
    public function call(
        string $id,
        string $method,
        array $args,
        string $mode,
        callable $can,
        ?array $scope = null,
    ): mixed {
        $descriptor = $this->get($id);

        if ($descriptor === null) {
            throw CapabilityDenied::unknown($id);
        }

        if ($scope !== null && !in_array($id, $scope, true)) {
            throw CapabilityDenied::scope($id);
        }

        $target = $descriptor->method($method);

        if ($target === null) {
            throw CapabilityDenied::unknown($id, $method, array_keys($descriptor->methods));
        }

        if ($mode === 'readonly' && $target->mutates()) {
            throw CapabilityDenied::readonly($id, $method);
        }

        $permission = $target->meta->permission;

        if (!ToolRegistry::permits($permission, $can)) {
            throw CapabilityDenied::permission($id, $method, implode("' or '", (array) $permission));
        }

        // A preview records the write and skips it; a script that branches on a write's result diverges here.
        if ($mode === 'preview' && $target->mutates()) {
            $this->intents[] = ['capability' => $id, 'method' => $method, 'args' => $args];

            return null;
        }

        $result = $target->reflection->invokeArgs($descriptor->instance, $target->bind($args));

        if ($target->mutates()) {
            $this->recordChanges($id, $method, $result);
        }

        return $result;
    }

    /**
     * A mutating method that returns no Change has no undo: a gap in the capability, not an error.
     */
    private function recordChanges(string $capability, string $method, mixed $result): void
    {
        if ($this->journal === null) {
            return;
        }

        foreach (is_array($result) ? $result : [$result] as $item) {
            if ($item instanceof Change) {
                $this->journal->record($this->run, $capability, $method, $item);
            }
        }
    }

    /**
     * @param  ReflectionClass<object>  $reflection
     * @return array<string, CapabilityMethod>
     */
    private function resolveMethods(ReflectionClass $reflection): array
    {
        $methods = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $attribute = $method->getAttributes(Method::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;

            if ($attribute === null || $method->isStatic()) {
                continue;
            }

            $methods[$method->getName()] = new CapabilityMethod($method->getName(), $attribute->newInstance(), $method);
        }

        return $methods;
    }
}
