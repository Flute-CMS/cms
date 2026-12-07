<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Hybridauth\Adapter\FilterService;
use Hybridauth\HttpClient\HttpClientInterface;
use Hybridauth\Storage\StorageInterface;

/** Answers queued bodies in order and records every request. */
final class QueuedHttpClient implements HttpClientInterface
{
    /** @var list<array{uri: string, method: string, parameters: array<string, mixed>, headers: array<string, string>}> */
    public array $requests = [];

    /** @param list<string> $bodies */
    public function __construct(
        private array $bodies,
    ) {
    }

    public function request($uri, $method = 'GET', $parameters = [], $headers = [], $multipart = false)
    {
        $this->requests[] = ['uri' => $uri, 'method' => $method, 'parameters' => $parameters, 'headers' => $headers];

        return array_shift($this->bodies) ?? '';
    }

    public function getResponseBody()
    {
        return '';
    }

    public function getResponseHeader()
    {
        return [];
    }

    public function getResponseHttpCode()
    {
        return 200;
    }

    public function getResponseClientError()
    {
        return null;
    }
}

final class MemoryStorage implements StorageInterface
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public array $data = [],
    ) {
    }

    public function get($key)
    {
        return $this->data[$key] ?? null;
    }

    public function set($key, $value): void
    {
        $this->data[$key] = $value;
    }

    public function delete($key): void
    {
        unset($this->data[$key]);
    }

    public function deleteMatch($key): void
    {
        foreach (array_keys($this->data) as $stored) {
            if (str_contains($stored, $key)) {
                unset($this->data[$stored]);
            }
        }
    }

    public function clear(): void
    {
        $this->data = [];
    }
}

/** Stands in for the callback query string. */
final class ArrayFilterService extends FilterService
{
    /** @param array<string, string> $input */
    public function __construct(
        private array $input,
    ) {
    }

    public function filterInput($type, $var_name, $filter = FILTER_UNSAFE_RAW, $options = 0): mixed
    {
        return $this->input[$var_name] ?? null;
    }
}
