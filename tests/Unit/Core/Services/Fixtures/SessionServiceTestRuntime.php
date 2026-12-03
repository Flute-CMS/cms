<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services\Fixtures;

use Flute\Core\Support\FluteRequest;

final class SessionServiceTestRuntime
{
    public static array $config = [];
    public static array $appValues = [];
    public static array $cookies = [];
    public static ?FluteRequest $request = null;
    public static ?string $lang = null;

    public static function reset(): void
    {
        self::$config = [
            'app.session' => [],
            'app.url' => 'https://cms.test',
        ];
        self::$appValues = [
            'lang.available' => ['en', 'ru'],
            'lang.locale' => 'en',
        ];
        self::$cookies = [];
        self::$request = FluteRequest::create('https://cms.test', 'GET');
        self::$lang = null;
    }

    public static function config(?string $key, mixed $default = null): mixed
    {
        return $key === null ? self::$config : self::$config[$key] ?? $default;
    }

    public static function app(?string $name = null): mixed
    {
        if ($name !== null) {
            return self::$appValues[$name] ?? null;
        }

        return new class {
            public function setLang(string $lang): void
            {
                SessionServiceTestRuntime::$lang = $lang;
            }
        };
    }

    public static function cookie(): object
    {
        return new class {
            public function get(string $key, mixed $default = null): mixed
            {
                return SessionServiceTestRuntime::$cookies[$key] ?? $default;
            }

            public function has(string $key): bool
            {
                return array_key_exists($key, SessionServiceTestRuntime::$cookies);
            }
        };
    }
}
