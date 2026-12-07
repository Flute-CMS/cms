<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Action;

use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\ElevationClass;
use InvalidArgumentException;
use RuntimeException;

/**
 * A registered, named admin action; never invoked by reflecting a method name off a request.
 */
final class ActionDescriptor
{
    /** @var callable|class-string|null */
    private $handler;

    /** @var string[] */
    private array $permissions = [];

    /** @var bool|callable(PageContext): (bool|string) */
    private $elevation = false;

    private ElevationClass $elevationClass = ElevationClass::Strict;

    /** @var (callable(PageContext): ?int)|null */
    private $elevationAccount = null;

    private ?string $routeParam = null;

    /**
     * Per-record guard. Null means no record gate (inert).
     *
     * @var array{resolver: callable(PageContext): ?object, ability: string, fallback: ?string}|null
     */
    private ?array $recordGuard = null;

    private bool $readOnly = false;

    private bool $background = false;

    private function __construct(
        private string $name,
    ) {
    }

    public static function make(string $name): self
    {
        if ($name === '') {
            throw new InvalidArgumentException('Action name cannot be empty.');
        }

        return new self($name);
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * @param string|string[] $permission
     */
    public function authorize(string|array $permission): self
    {
        $this->permissions = array_values(array_filter((array) $permission, static fn($p) => $p !== '' && $p !== null));

        return $this;
    }

    /**
     * @param callable|class-string $handler
     */
    public function handler(callable|string $handler): self
    {
        $this->handler = $handler;

        return $this;
    }

    public function routeParam(string $param): self
    {
        $this->routeParam = $param;

        return $this;
    }

    /**
     * Per-record gate: a policy decides when one covers the record, otherwise the fallback permission; never default-denies.
     *
     * @param callable(PageContext): ?object $recordResolver
     */
    public function authorizeRecord(
        callable $recordResolver,
        string $ability,
        ?string $fallbackPermission,
    ): self {
        if ($ability === '') {
            throw new InvalidArgumentException('Record ability cannot be empty.');
        }

        $this->recordGuard = [
            'resolver' => $recordResolver,
            'ability' => $ability,
            'fallback' => $fallbackPermission,
        ];

        return $this;
    }

    public function hasRecordGuard(): bool
    {
        return $this->recordGuard !== null;
    }

    /**
     * @return array{resolver: callable(PageContext): ?object, ability: string, fallback: ?string}|null
     */
    public function recordGuard(): ?array
    {
        return $this->recordGuard;
    }

    /**
     * Step-up (re-confirmation) before the action runs; enforced only when auth.step_up_enabled is set.
     * A predicate may return a non-empty string instead of true: it names what is being changed in the sudo prompt.
     * `$class` is how fresh the confirmation must be. An action of the moderation class names the account it acts
     * on with `$account`: on one's own account it is asked as strict.
     *
     * @param bool|callable(PageContext): (bool|string) $required
     * @param (callable(PageContext): ?int)|null $account
     */
    public function requiresElevation(
        bool|callable $required = true,
        ElevationClass $class = ElevationClass::Strict,
        ?callable $account = null,
    ): self {
        $this->elevation = $required;
        $this->elevationClass = $class;
        $this->elevationAccount = $account;

        return $this;
    }

    public function elevationClass(): ElevationClass
    {
        return $this->elevationClass;
    }

    public function elevationAccount(PageContext $context): ?int
    {
        return $this->elevationAccount === null ? null : ( $this->elevationAccount )($context);
    }

    public function needsElevation(PageContext $context): bool
    {
        if (is_callable($this->elevation)) {
            return (bool) ( $this->elevation )($context);
        }

        return $this->elevation === true;
    }

    public function elevationReason(PageContext $context): ?string
    {
        $result = is_callable($this->elevation) ? ( $this->elevation )($context) : null;

        return is_string($result) && $result !== '' ? $result : null;
    }

    /**
     * @return string[]
     */
    public function permissions(): array
    {
        return $this->permissions;
    }

    /** Changes nothing (a lookup, a check, a preview payload): leaves no audit row. */
    public function readOnly(): self
    {
        $this->readOnly = true;

        return $this;
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    /** Sent by the page on its own (a view counter, read marks): a refused write skips it without a toast. */
    public function background(): self
    {
        $this->background = true;

        return $this;
    }

    public function isBackground(): bool
    {
        return $this->background;
    }

    public function getRouteParam(): ?string
    {
        return $this->routeParam;
    }

    public function isAuthorized(PageContext $context): bool
    {
        if ($this->permissions === []) {
            return true;
        }

        return $context->can($this->permissions);
    }

    /**
     * Runs the handler; class-string handlers resolve through the registry's resolver, keeping this VO container-agnostic.
     * @param callable(class-string): callable $resolver
     */
    public function run(PageContext $context, callable $resolver): ActionResult
    {
        if ($this->handler === null) {
            throw new RuntimeException(sprintf('Action "%s" has no handler.', $this->name));
        }

        $callable = $this->handler;
        if (is_string($callable) && class_exists($callable)) {
            $callable = $resolver($callable);
        }
        if (!is_callable($callable)) {
            throw new RuntimeException(sprintf('Action "%s" handler is not callable.', $this->name));
        }

        $result = $callable($context);

        if (!$result instanceof ActionResult) {
            throw new RuntimeException(sprintf('Action "%s" handler must return an ActionResult.', $this->name));
        }

        return $result;
    }
}
