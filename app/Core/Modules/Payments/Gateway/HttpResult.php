<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

/** What a gateway API answered. A non-2xx status is an answer, not an exception. */
final class HttpResult
{
    public function __construct(
        public readonly int $status,
        private readonly string $body,
    ) {
    }

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * @param ?string $path dot path such as 'a.b.0.c'
     *
     * @return mixed the whole document ([] when the body is not JSON), or the value at the path (null when absent)
     */
    public function json(?string $path = null): mixed
    {
        $data = json_decode($this->body, true);
        $data = is_array($data) ? $data : [];

        if ($path === null) {
            return $data;
        }

        foreach (explode('.', $path) as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }

    public function body(): string
    {
        return $this->body;
    }
}
