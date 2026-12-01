<?php

declare(strict_types = 1);

namespace Flute\Admin\UI;

use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Immutable request-scoped context for pages and handlers. Entity identity comes from the URL, never POST.
 */
final class PageContext
{
    /**
     * @param array<string, mixed>      $input       request body/query input
     * @param array<string, mixed>      $routeParams trusted route parameters
     * @param (callable(string[]): bool)|null $authorizer permission checker; without one every check is denied
     * @param array<string, mixed>      $files       uploaded files by field name, as the request holds them
     */
    public function __construct(
        private array $input = [],
        private array $routeParams = [],
        private $authorizer = null,
        private array $files = [],
    ) {
    }

    /**
     * A context that passes every permission check; for tests and CLI tooling only.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $routeParams
     * @param array<string, mixed> $files
     */
    public static function permissive(array $input = [], array $routeParams = [], array $files = []): self
    {
        return new self($input, $routeParams, static fn(array $permissions): bool => true, $files);
    }

    /**
     * The uploaded file of a field, unchecked: check it with {@see \Flute\Core\Wire\WireUpload::take()}.
     */
    public function file(string $key): ?UploadedFile
    {
        $file = Arr::get($this->files, $key);

        return $file instanceof UploadedFile ? $file : null;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->input, $key, $default);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->input;
    }

    /**
     * @param string[] $keys
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            if (is_string($key) && array_key_exists($key, $this->input)) {
                $result[$key] = $this->input[$key];
            }
        }

        return $result;
    }

    public function has(string $key): bool
    {
        return Arr::has($this->input, $key);
    }

    public function routeParam(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    /**
     * @param string|string[] $permission
     */
    public function can(string|array $permission): bool
    {
        if ($this->authorizer === null) {
            return false;
        }

        return ( $this->authorizer )(array_values((array) $permission));
    }

    /**
     * Child context with overridden input (e.g. a dirty-field subset); route params and the authorizer are kept.
     *
     * @param array<string, mixed> $input
     */
    public function withInput(array $input): self
    {
        return new self($input, $this->routeParams, $this->authorizer, $this->files);
    }
}
