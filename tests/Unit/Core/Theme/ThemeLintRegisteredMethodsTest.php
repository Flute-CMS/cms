<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\ORM\Select;
use Flute\Core\Theme\Authoring\ThemeLint;
use Flute\Core\Theme\Authoring\ThemeLintHelpers;
use Flute\Core\Theme\Authoring\ThemeLintMethods;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Support\Collection;

final class ThemeLintRegisteredMethodsTest extends FluteTestCase
{
    public function test_a_registered_name_passes_only_where_view_values_are_read(): void
    {
        $view = '{{ $board->exampleThreads($page)->first() }}';
        self::assertNotSame([], ThemeLint::issuesOf('views/x.blade.php', $view));

        ThemeLintMethods::register('exampleThreads');

        self::assertSame([], ThemeLint::issuesOf('views/x.blade.php', $view));
        self::assertSame([], ThemeLint::issuesOf('views/x.blade.php', '<x-a :n="$a->b->exampleThreads()" />'));

        foreach ([
            '{{ user()->exampleThreads() }}',
            '{{ $attributes->exampleThreads() }}',
            '{{ $board->exampleThreads()->delete() }}',
            '{{ $board->exampleThreads()->map("system") }}',
            '{{ $board->exampleThreads()->each($f) }}',
            '{{ $board->exampleThreads()->sortBy(["A", "b"]) }}',
            '@php $s = user(); @endphp {{ $s->find(1)?->getDisplayName() }}',
        ] as $source) {
            self::assertNotSame([], ThemeLint::issuesOf('views/x.blade.php', $source), $source);
        }
    }

    public function test_a_name_that_writes_queries_or_calls_cannot_be_registered(): void
    {
        $names = [
            ...ThemeLintMethods::UNREGISTRABLE,
            ...array_keys(ThemeLintMethods::CALLABLE_ARGUMENT),
            ...array_diff(array_map(static fn(\ReflectionMethod $m): string => strtolower(
                $m->getName(),
            ), ( new \ReflectionClass(\Flute\Core\Services\UserService::class) )->getMethods(\ReflectionMethod::IS_PUBLIC)), ThemeLintMethods::DIRECT['user']),
            '__call',
            '__invoke',
            'getRepository',
            'Query',
            'a-b',
            '1x',
            '',
        ];

        foreach ($names as $name) {
            try {
                ThemeLintMethods::register('exampleOk', $name);
                $refused = false;
            } catch (\InvalidArgumentException) {
                $refused = true;
            }

            self::assertTrue($refused, "->{$name}() was registered");
        }

        self::assertNotContains('exampleok', ThemeLintMethods::registered());
    }

    public function test_what_every_helper_returns_is_read_from_its_declaration(): void
    {
        $results = ThemeLintHelpers::results();

        self::assertSame([\Flute\Core\Support\UrlSupport::class], $results['url'] ?? null);
        self::assertSame([\Flute\Core\Markdown\Parser::class], $results['markdown'] ?? null);
        self::assertSame([\Flute\Core\Services\UserService::class], $results['user'] ?? null);
        self::assertArrayNotHasKey('frame', $results);
        self::assertArrayNotHasKey('__', $results);

        foreach (['external', 'isActive', 'parseMarkdown', 'getContainer'] as $name) {
            try {
                ThemeLintMethods::register($name);
                self::fail("->{$name}() of a helper's result was registered");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** What the core objects a view can hold do with a name: every such name is refused or already ruled. */
    public function test_every_vendor_method_that_writes_queries_or_calls_is_unregistrable(): void
    {
        $dangerous = [
            ...$this->methods(ActiveRecord::class, static fn(): bool => true),
            ...$this->methods(
                Select::class,
                static fn(string $name): bool => preg_match('/^(fetch|build|sql|get)/i', $name) === 1,
            ),
            ...$this->methods(
                Collection::class,
                static fn(string $name, string $body): bool => (
                    preg_match(
                        '/useAsCallable|valueRetriever|operatorForWhere|callable|Closure|\$callback|new \$class|static::macro|->macro/',
                        $body,
                    ) === 1
                ),
            ),
        ];

        $holes = [];

        foreach (array_unique($dangerous) as $name) {
            if (str_starts_with($name, '__')) {
                continue;
            }

            $ruled =
                in_array($name, ThemeLintMethods::UNREGISTRABLE, true)
                || isset(ThemeLintMethods::CALLABLE_ARGUMENT[$name]);

            if (!$ruled && ( !in_array($name, ThemeLintMethods::VALUE, true) || $this->callsArgument($name) )) {
                $holes[] = $name;
            }
        }

        self::assertSame([], $holes);
    }

    /**
     * @param class-string $class
     * @param callable(string, string): bool $keep
     * @return list<string> lowercase public method names
     */
    private function methods(string $class, callable $keep): array
    {
        $names = [];

        foreach (( new \ReflectionClass($class) )->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $file = $method->getFileName();
            $lines = $file === false ? [] : (array) file($file);
            $body = implode('', array_slice(
                $lines,
                (int) $method->getStartLine() - 1,
                (int) $method->getEndLine() - (int) $method->getStartLine() + 1,
            ));

            if ($keep($method->getName(), (string) $body)) {
                $names[] = strtolower($method->getName());
            }
        }

        return $names;
    }

    private function callsArgument(string $name): bool
    {
        $method = new \ReflectionMethod(Collection::class, $name);
        $file = (string) $method->getFileName();
        $body = implode('', array_slice(
            (array) file($file),
            (int) $method->getStartLine() - 1,
            (int) $method->getEndLine() - (int) $method->getStartLine() + 1,
        ));

        return preg_match('/useAsCallable|valueRetriever|operatorForWhere|callable|\$callback/', $body) === 1;
    }
}
