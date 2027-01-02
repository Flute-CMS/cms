<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

use Flute\Core\Theme\Authoring\ThemeLint;
use Flute\Tests\Support\FluteTestCase;

final class ThemeLintCallsTest extends FluteTestCase
{
    /**
     * What the standard theme, trusted core code, still calls outside the lists a generated theme gets. `auth`: this
     * process has no app, so Blade compiles @auth as Laravel's own `auth()->guard()`; the app compiles Flute's.
     */
    private const STANDARD_REFUSED_HELPERS = [
        'auth',
        'cookie',
        'events',
        'file_exists',
        'filemtime',
        'flash',
        'get_defined_vars',
        'notification',
        'payments',
        'session',
    ];

    public function test_calls_outside_the_lists_are_refused(): void
    {
        $rejected = [
            '{{ \Flute\Core\Database\Entities\User::query()->fetchAll() }}' => 'User::query()',
            '{{ fs()->remove(path("app")) }}' => 'fs()',
            "@if(\n    file_put_contents('x', 'y')\n) x @endif" => 'file_put_contents',
            "@if(\n    exec_like('id')\n) x @endif" => 'exec_like()',
            '{{ cache()->clear() }}' => 'cache()',
            '{{ storage("x") }}' => 'storage()',
            '{{ app(\Flute\Core\Database\DatabaseConnection::class) }}' => 'app() is available',
            '{{ config()->set("app.debug", true) }}' => 'config() is readable',
            '{{ config("app.name")->x() }}' => 'config() is readable',
            '{{ self::boot() }}' => 'self::boot()',
            "@use('Flute\\Core\\Database\\Entities\\User', 'SectionText') {{ SectionText::of('x') }}" => 'SectionText::of()',
            '@php $f = "exec"; @endphp {{ $f("id") }}' => 'dynamic calls',
            '{{ array_map("system", ["id"]) }}' => 'inline closure',
            '{{ \Flute\Core\Seo\AppIcons::refresh() }}' => 'AppIcons::refresh()',
            '@if(user() x @endif' => 'never closes',
            '@php($x = \'\') {{ "file_put_contents{$x}"(\'x.php\', \'a\') }}' => 'dynamic calls',
            "{{ <<<EOT\nsystem\nEOT('id') }}" => 'dynamic calls',
            "{{ ['Foo', 'bar']() }}" => 'dynamic calls',
            '{{ $obj->{"x"}() }}' => 'dynamic calls',
            '{{ (fn() => 1)() }}' => 'dynamic calls',
            // With short tags on, PHP itself opens at the `<?` and the view is refused before its calls are read.
            "{{ collect(['<?php' => public_path('x.php')])->each('file_put_contents') }}" => filter_var(
                ini_get('short_open_tag'),
                FILTER_VALIDATE_BOOL,
            )
                ? 'raw PHP'
                : 'inline closure',
            "{{ collect([1])->sortBy(['a', 'b']) }}" => 'inline closure',
            '@php $c = collect([1]); @endphp {{ $c->map("system") }}' => 'inline closure',
            '{{ $items->each->delete() }}' => 'calls ->delete()',
            '{{ user()->getCurrentUser()->delete() }}' => 'calls ->delete()',
            '{{ public_path()->x() }}' => 'calls ->x()',
            "@php(\$c = collect(['x'])) {{ \$c->reduce('str' . 'len', 0) }}" => 'calls ->reduce()',
            '{{ $board->threads("latest") }}' => 'calls ->threads()',
            '@php($u = user()->getCurrentUser()) {{ collect($u->findAll())->count() }}' => 'calls ->findAll()',
            '<x-icon :path="shell_exec(\'id\')" />' => 'shell_exec',
            "<x-icon :path='system(\"id\")' />" => 'system',
            '<x-icon :path="exec_like(1)" />' => 'exec_like()',
            '<x-icon :$app />' => '$app',
            "{{ include __DIR__ . '/../x.svg' }}" => 'include/require',
            '{{ `id` }}' => 'backticks',
            '{{ $app->get(\Flute\Core\Database\DatabaseConnection::class) }}' => '$app',
            '{{ $__env->make("x") }}' => '$__env',
            '{{ ${"app"}->get("x") }}' => 'variable variables',
            '@php $all = get_defined_vars(); @endphp' => 'get_defined_vars()',
            "{{ filter_var('id', FILTER_CALLBACK, ['options' => 'system']) }}" => 'filter_var() takes',
            "{{ filter_var('id', 1024, ['options' => 'system']) }}" => 'filter_var() takes',
            "{{ filter_var('id', 1 << 10, ['options' => 'system']) }}" => 'filter_var() takes',
            '{{ filter_var(...$args) }}' => 'filter_var() takes',
            '{{ array_filter(...$args) }}' => 'inline closure',
            '<x-button bind:href="shell_exec(\'id\')">Open</x-button>' => 'shell_exec',
            "<x-a @class(['a' => 1]) bind:href=\"exec_like()\" />" => 'exec_like()',
            '{{ namespace\exec_like("id") }}' => 'exec_like()',
            // Inside a component tag Blade turns the double quotes of @class/@style into single ones: the string is code.
            '<x-button @class(["a\' . shell_exec(\'id\') . \'b"]) />' => 'shell_exec',
            '<x-button @style(["color: \' . exec_like(\'id\') . \'"]) />' => 'exec_like()',
            '<x-card><x-slot:title @class(["a\' . exec_like() . \'b"])>T</x-slot></x-card>' => 'exec_like()',
            "<x-a @class(['a' => \$x->delete()]) />" => 'calls ->delete()',
            '{{ $errors[0]->map("system") }}' => 'inline closure',
            '{{ $errors->x->each("system") }}' => 'inline closure',
            '@php $errors = [collect([1])]; @endphp' => '$errors belongs to Blade',
            '@foreach ($items as $errors) x @endforeach' => '$errors belongs to Blade',
            '@foreach ($items as $k => $component) x @endforeach' => '$component belongs to Blade',
            '{{ [$attributes] = [1] }}' => '$attributes belongs to Blade',
            "@aware(['__env'])" => '@props and @aware may not name $__env',
            "@aware(['errors' => null])" => '@props and @aware may not name $errors',
            "@props(['__componentOriginal" . str_repeat('a', 32) . "' => 1])" => '@props and @aware may not name',
            "@props(['__attributesOriginal" . str_repeat('a', 32) . "' => 1])" => '@props and @aware may not name',
            // What Blade writes passes only where a token beside it is Blade's own; written by hand it is refused.
            '{{ ${{-- x --}}__env->make("x") }}' => '$app, $this, $__env',
            '{{ \{{-- x --}}Illuminate\Support\Arr::except([], []) }}' => 'Arr::except()',
            "{!! \\Illuminate\\Support\\Arr::except(get_defined_vars(), ['__data']) !!}" => 'Arr::except()',
            "{{ array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]) }}" => 'get_defined_vars()',
            "@include('x', ['f' => array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1])])" => 'get_defined_vars()',
            "@include('x', collect(array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1])))" => 'get_defined_vars()',
            "@include('x', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1])['__env'])" => 'get_defined_vars()',
            '{{ \Illuminate\View\AnonymousComponent::ignoredParameterNames() }}' => 'ignoredParameterNames()',
            '{{ \Illuminate\View\ComponentAttributeBag::extractPropNames([]) }}' => 'extractPropNames()',
            // Directives of the newer Blade that bring a name or a helper the engine does not have.
            "@use('function system as e') {{ e('id') }}" => 'use',
            "@use('\\Flute\\Core\\Database\\DatabaseConnection', 'Db') {{ Db::x() }}" => 'use',
            "@session('status') {{ \$value }} @endsession" => 'Blade wrote $__sessionArgs',
            "@context('trace') {{ \$value }} @endcontext" => 'Blade wrote $__contextArgs',
            "{!! \\Illuminate\\Support\\Facades\\Blade::check('auth') !!}" => 'Blade::check()',
            "{{ app('Flute\\Core\\Template\\TemplateAssets')->assetFunction('x') }}" => 'app() is available',
            "{{ app('Flute\\\\Core\\\\Template\\\\TemplateAssets')->assetFunction('x') }}" => 'app() is available',
            '@foreach (new \Flute\Core\Seo\AppIcons() as $y) x @endforeach' => 'dynamic calls and `new`',
            "{{ (new ReflectionClass('X'))->getConstructor() }}" => 'dynamic calls and `new`',
            '{{ $__defined_vars = get_defined_vars() }}' => '$app, $this, $__env',
            "@foreach (array_filter(\$a, 'system', ARRAY_FILTER_USE_KEY) as \$k => \$v) x @endforeach" => 'inline closure',
            '{{ ${"app"} }}' => 'cannot tell',
            "<x-card {{ \$attributes->each('system') }} />" => 'inline closure',
            // Said in Blade terms: the line of a parse error is one of the compiled PHP.
            '@once x @endonce' => "write @once('name')",
            "<x-card>\n body" => 'a block is not closed',
            '{{ $a + }}' => 'not valid PHP near a {{ }} echo (`echo e($a +);`)',
        ];

        foreach ($rejected as $source => $why) {
            $this->assertStringContainsString(
                $why,
                implode(' | ', ThemeLint::issuesOf('views/x.blade.php', $source)),
                $source,
            );
        }
    }

    public function test_view_helpers_and_comments_pass(): void
    {
        $view = <<<'BLADE'
            {{-- a note (with words that look like calls) --}}
            <title>{{ \Flute\Core\Template\SectionText::of('title') }}</title>
            @if (
                user()->isLoggedIn()
                && in_array(app()->getLang(), ['en', 'ru'], true)
            )
                {{ __('def.home') }} {{ config('app.name') }} {{ mb_strtoupper(url('/')) }}
            @endif
            @foreach (array_map(fn($item) => $item['id'], $items) as $id) {{ $id }} @endforeach
            {{ \Illuminate\Support\Str::limit($text, 10) }} {{ \Flute\Core\Seo\AppIcons::url('x.png') }}
            {{ collect($items)->map(fn($item) => $item['id'])->sortBy('name')->values()->implode(',') }}
            {{ trans_choice('def.items', count($items)) }} {{ now()->format('Y') }}
            {{ carbon($at)->diffForHumans() }} {{ user()->getCurrentUser()?->getDisplayName() }}
            {{ request()->getPathInfo() }} {{ url('/x')->addParams(['a' => 1]) }} {{ navbar()->topLevel() }}
            <x-card :count="count($items)" ::label="text" :$icon class="{{ $attributes->get('class') }}" />
            {{ filter_var($open, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) }} {{ count(array_filter([...$a, $b])) }}
            {{ $errors->has('email') }} {{ $slot->isNotEmpty() }} {{ strlen("a{$b}c") }}
            {{ collect($items)->filter(function ($item) use ($type) { return $item === $type; })->count() }}
            <style>@media (min-width: calc(10px + 1em)) { .a { color: red; } }</style>
            BLADE;

        $this->assertSame([], ThemeLint::issuesOf('views/layouts/app.blade.php', $view));
    }

    public function test_what_blade_writes_around_the_view_passes(): void
    {
        $view = <<<'BLADE'
            @props(['type' => 'primary', 'size'])
            @aware(['color'])
            <div @class(["a' . shell_exec('id') . 'b"])>{{ $type }}</div>
            <x-button @class(['a' => $type === 'primary']) @style(['color: red' => true]) :href="url('/x')">Go</x-button>
            <x-card><x-slot:title class="t">Title</x-slot> {{ $slot }}</x-card>
            @error('email') <p>{{ $message }}</p> @enderror
            @include('x.y', ['a' => 1]) @includeWhen($type, 'x.z')
            @includeIf('x.y') @includeUnless($type, 'x.z') @includeFirst(['x.y', 'x.z']) @includeIsolated('x.y')
            @hasStack('scripts') x @endif <input aria-busy="@bool($type)">
            @pushIf($type, 'scripts') a @elsePush('styles') b @endPushIf
            @forelse ($items as $item) {{ $loop->index }} @empty none @endforelse
            @push('scripts') x @endpush @stack('scripts') @section('a') b @endsection @yield('a') @csrf
            @foreach ($items as $slot => [$value, $label]) {{ $label }} @endforeach
            <x-card class="a" {{ $attributes }} /> <x-card {{ $attributes->merge(['class' => 'a']) }} />
            <x-card {{ $attributes->except('class') }}><x-slot:title {{ $attributes }}>T</x-slot></x-card>
            BLADE;

        $this->assertSame([], ThemeLint::issuesOf('views/components/x.blade.php', $view));
    }

    public function test_a_theme_file_that_is_not_a_view_holds_no_php_open_tag(): void
    {
        foreach ([
            'assets/a.svg' => '<?php system(1);',
            'assets/b.png' => "\x89PNG<?=1",
            'x.json' => '{"a":"<?"}',
        ] as $file => $source) {
            self::assertNotSame([], ThemeLint::issuesOf($file, $source), $file);
        }

        self::assertSame([], ThemeLint::issuesOf('assets/c.svg', '<?xml version="1.0"?><svg/>'));
        self::assertSame([], ThemeLint::issuesOf('assets/d.png', "\x89PNG<?x"));
    }

    public function test_constructs_and_bound_attributes_are_checked_for_a_caller_with_its_own_call_list(): void
    {
        foreach (["{{ include 'x.svg' }}", '{{ `id` }}', '<x-icon :path="shell_exec(\'id\')" />'] as $source) {
            self::assertNotSame([], ThemeLint::issuesOf('views/x.blade.php', $source, callLists: false), $source);
        }
    }

    public function test_the_standard_theme_calls_no_refused_helper_beyond_its_known_ones(): void
    {
        $refused = [];
        $root = dirname(__DIR__, 4) . '/app/Themes/standard/views';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!str_ends_with((string) $file, '.blade.php')) {
                continue;
            }

            foreach (ThemeLint::issuesOf('views/x.blade.php', (string) file_get_contents((string) $file)) as $issue) {
                $this->assertStringNotContainsString('never closes', $issue, (string) $file);

                if (preg_match('/^calls (\w+)\(\)/', $issue, $m) === 1) {
                    $refused[$m[1]] = true;
                }
            }
        }

        $refused = array_keys($refused);
        sort($refused);

        $this->assertSame(self::STANDARD_REFUSED_HELPERS, $refused);
    }
}
