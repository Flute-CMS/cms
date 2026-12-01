<?php

declare(strict_types = 1);

namespace Flute\Core\Http;

use Flute\Core\Http\Exceptions\ValidationException;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Validator\FluteValidator;
use Illuminate\Support\Arr;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Request-DTO contract: one typed Request per action; typed accessors read validated data only.
 */
abstract class FormRequest
{
    /** @var array<string, mixed>|null */
    private ?array $validated = null;

    public function __construct(
        private ?FluteRequest $request = null,
        private ?FluteValidator $validator = null,
    ) {
    }

    /**
     * Validation rules in FluteValidator format (pattern => 'rule|rule:param').
     *
     * @return array<string, string|array<int, string>>
     */
    abstract public function rules(): array;

    /**
     * Custom validation messages (FluteValidator format).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [];
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Runs authorization and validation. Idempotent for valid input.
     *
     * @throws HttpException 403 when authorize() denies access
     * @throws ValidationException when validation fails (mapped to 422)
     */
    public function validate(): static
    {
        if ($this->validated !== null) {
            return $this;
        }

        if (!$this->authorize()) {
            throw new HttpException(403, 'Forbidden.');
        }

        $input = $this->request()->input();
        $input = is_array($input) ? $input : [];

        $validator = $this->validator();
        $validator->validate($input, $this->rules(), $this->messages());

        if ($validator->hasErrors()) {
            throw new ValidationException($validator->getErrors()->toArray());
        }

        $this->validated = $this->extractValidated($input);

        return $this;
    }

    /**
     * Validated data only — input keys covered by rules().
     *
     * @return array<string, mixed>
     */
    public function validated(): array
    {
        $this->validate();

        return $this->validated ?? [];
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->value($key);

        return is_scalar($value) ? (string) $value : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->value($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function float(string $key, float $default = 0.0): float
    {
        $value = $this->value($key);

        return is_numeric($value) ? (float) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->value($key);

        if (is_bool($value)) {
            return $value;
        }

        if (is_scalar($value)) {
            return filter_var((string) $value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default;
        }

        return $default;
    }

    /**
     * @param array<int|string, mixed> $default
     * @return array<int|string, mixed>
     */
    public function array(string $key, array $default = []): array
    {
        $value = $this->value($key);

        return is_array($value) ? $value : $default;
    }

    protected function request(): FluteRequest
    {
        return $this->request ??= app(FluteRequest::class);
    }

    protected function validator(): FluteValidator
    {
        return $this->validator ??= new FluteValidator();
    }

    private function value(string $key): mixed
    {
        return Arr::get($this->validated(), $key);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function extractValidated(array $input): array
    {
        $validated = [];

        foreach (array_keys($this->rules()) as $pattern) {
            $pattern = (string) $pattern;
            $root = explode('.', $pattern, 2)[0];

            if ($root === '' || $root === FluteValidator::WILD) {
                continue;
            }

            // Copy only the exact dotted path: the whole root would leak unvalidated siblings into validated().
            if (str_contains($pattern, '.') && !str_contains($pattern, FluteValidator::WILD)) {
                if (Arr::has($input, $pattern)) {
                    Arr::set($validated, $pattern, Arr::get($input, $pattern));
                }

                continue;
            }

            if (array_key_exists($root, $validated)) {
                continue;
            }

            // Root key or wildcard pattern ('items.*.name'): the validator has
            // checked every element, the whole root is the validated unit.
            if (array_key_exists($root, $input)) {
                $validated[$root] = $input[$root];
            }
        }

        return $validated;
    }
}
