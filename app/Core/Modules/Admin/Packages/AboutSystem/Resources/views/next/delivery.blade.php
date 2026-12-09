@php
    /** @var list<array{key: string, severity: string, params: array<string, string>, fix: null|array{target: string, snippet: string}}> $findings */
    $order = ['danger' => 0, 'warning' => 1, 'notice' => 2, 'ok' => 3];
    $first = array_shift($findings);
    usort($findings, static fn ($a, $b) => ($order[$a['severity']] ?? 9) <=> ($order[$b['severity']] ?? 9));
    if ($first !== null) {
        array_unshift($findings, $first);
    }
@endphp
<div class="flute-attn flute-about-delivery">
    @foreach($findings as $item)
        @php
            $key = 'delivery.' . $item['key'];
            if (in_array($item['key'], ['memory_limit', 'upload_max_filesize', 'post_max_size'], true)) {
                $item['params']['value'] = \Flute\Admin\Packages\AboutSystem\Support\AboutEnvironment::iniSize($item['params']['value'] ?? '');
            }
            $text = __($key . '.text', $item['params']);
            $high = in_array($item['severity'], ['danger', 'warning'], true);
        @endphp
        <div class="flute-attn__row {{ $high ? 'flute-attn__row--high' : '' }}">
            <span class="flute-attn__dot {{ $item['severity'] === 'ok' && !$loop->first ? 'flute-attn__dot--clear' : '' }}" aria-hidden="true"></span>
            <div class="flute-attn__bd">
                <b class="flute-attn__title">{{ __($key . '.title', $item['params']) }}</b>
                @if($text !== '' && $text !== $key . '.text')
                    <p class="flute-attn__desc">{{ $text }}</p>
                @endif
                @if($item['fix'] !== null)
                    <details class="flute-about-delivery__fix">
                        <summary>{{ __('delivery.snippet', ['target' => $item['fix']['target']]) }}</summary>
                        <div class="flute-about-delivery__code">
                            <pre><code>{{ $item['fix']['snippet'] }}</code></pre>
                            <button type="button" class="flute-copy-row__btn" data-flute-copy="{{ $item['fix']['snippet'] }}"
                                data-tooltip="{{ __('def.copy') }}" aria-label="{{ __('def.copy') }}">
                                <x-icon path="sl.linear.copy" />
                            </button>
                        </div>
                    </details>
                @endif
            </div>
        </div>
    @endforeach
</div>
